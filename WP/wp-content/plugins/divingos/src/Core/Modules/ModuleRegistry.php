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
        if (!self::isActive($moduleKey)) {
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

    /**
     * Globally on: the module's status is 'active' and so is every module it
     * depends on (e.g. turning Dive Sites off also takes Maps off).
     */
    public static function isActive(string $moduleKey): bool
    {
        $rows = array_column(self::all(), null, 'key');

        return self::activeIn($moduleKey, $rows, []);
    }

    /** @param array<string, array> $rows @param array<string, true> $seen */
    private static function activeIn(string $key, array $rows, array $seen): bool
    {
        if (!isset($rows[$key]) || $rows[$key]['status'] !== 'active' || isset($seen[$key])) {
            return false;
        }
        $seen[$key] = true;
        foreach (self::dependencies($rows[$key]) as $dep) {
            if (!self::activeIn($dep, $rows, $seen)) {
                return false;
            }
        }

        return true;
    }

    /** @return string[] */
    public static function dependencies(array $module): array
    {
        $deps = json_decode((string) ($module['dependencies'] ?? '[]'), true);

        return is_array($deps) ? array_values(array_filter($deps, 'is_string')) : [];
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
