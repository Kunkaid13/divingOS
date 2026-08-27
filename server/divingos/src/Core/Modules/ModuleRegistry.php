<?php

declare(strict_types=1);

namespace DivingOS\Core\Modules;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;

/**
 * Reads the `modules` table (seeded from config/modules.php — brief §5).
 * Modules never contain hard-coded subscription logic; access is decided
 * here (status + module_entitlements), so a future billing system only
 * ever writes entitlement rows rather than being called from module code.
 */
final class ModuleRegistry
{
    public static function all(): array
    {
        return Connection::pdo()->query('SELECT * FROM modules ORDER BY name ASC')->fetchAll();
    }

    public static function find(string $key): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM modules WHERE `key` = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function isEnabledForAccount(string $moduleKey, int $accountId): bool
    {
        $module = self::find($moduleKey);
        if ($module === null || $module['status'] !== 'active') {
            return false;
        }

        $stmt = Connection::pdo()->prepare(
            'SELECT enabled FROM module_entitlements WHERE account_id = ? AND module_key = ?'
        );
        $stmt->execute([$accountId, $moduleKey]);
        $enabled = $stmt->fetchColumn();

        // No entitlement row yet = default access (no billing system exists yet).
        return $enabled === false ? true : (bool) $enabled;
    }

    public static function setStatus(string $moduleKey, string $status, ?int $adminUserId): void
    {
        Connection::pdo()
            ->prepare('UPDATE modules SET status = ?, updated_at = NOW() WHERE `key` = ?')
            ->execute([$status, $moduleKey]);

        AuditLogger::log('admin.module_status_changed', null, $adminUserId, 'module', null, [
            'module_key' => $moduleKey,
            'status' => $status,
        ]);
    }
}
