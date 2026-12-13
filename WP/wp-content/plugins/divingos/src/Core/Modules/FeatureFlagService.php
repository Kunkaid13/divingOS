<?php

declare(strict_types=1);

namespace DivingOS\Core\Modules;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;

/**
 * Global -> account override -> user override -> rollout percentage
 * (brief §20). Overrides win over the global switch so an account/user can
 * be opted in (or out) of a flag regardless of its global state.
 */
final class FeatureFlagService
{
    public static function isEnabled(string $key, ?int $accountId = null, ?int $userId = null): bool
    {
        $pdo = Connection::pdo();
        $stmt = $pdo->prepare('SELECT * FROM feature_flags WHERE `key` = ?');
        $stmt->execute([$key]);
        $flag = $stmt->fetch();

        if (!$flag) {
            return false;
        }

        if ($userId !== null) {
            $override = self::override($flag['id'], null, $userId);
            if ($override !== null) {
                return $override;
            }
        }

        if ($accountId !== null) {
            $override = self::override($flag['id'], $accountId, null);
            if ($override !== null) {
                return $override;
            }
        }

        if ($flag['enabled_global']) {
            return true;
        }

        if ($flag['rollout_percentage'] > 0 && $userId !== null) {
            $bucket = crc32($key . ':' . $userId) % 100;
            return $bucket < (int) $flag['rollout_percentage'];
        }

        return false;
    }

    private static function override(int $flagId, ?int $accountId, ?int $userId): ?bool
    {
        $pdo = Connection::pdo();

        if ($userId !== null) {
            $stmt = $pdo->prepare('SELECT enabled FROM feature_flag_overrides WHERE flag_id = ? AND user_id = ?');
            $stmt->execute([$flagId, $userId]);
        } else {
            $stmt = $pdo->prepare('SELECT enabled FROM feature_flag_overrides WHERE flag_id = ? AND account_id = ?');
            $stmt->execute([$flagId, $accountId]);
        }

        $value = $stmt->fetchColumn();

        return $value === false ? null : (bool) $value;
    }

    public static function all(): array
    {
        return Connection::pdo()->query('SELECT * FROM feature_flags ORDER BY `key` ASC')->fetchAll();
    }

    public static function setGlobal(string $key, bool $enabled, ?int $adminUserId): void
    {
        Connection::pdo()
            ->prepare('UPDATE feature_flags SET enabled_global = ?, updated_at = NOW() WHERE `key` = ?')
            ->execute([$enabled ? 1 : 0, $key]);

        AuditLogger::log('admin.feature_flag_changed', null, $adminUserId, 'feature_flag', null, [
            'flag_key' => $key,
            'enabled_global' => $enabled,
        ]);
    }
}
