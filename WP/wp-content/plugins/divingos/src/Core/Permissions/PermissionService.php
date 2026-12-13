<?php

declare(strict_types=1);

namespace DivingOS\Core\Permissions;

use DivingOS\Core\Database\Connection;

final class PermissionService
{
    public static function userCan(?array $user, ?int $accountId, string $capability): bool
    {
        if ($user === null) {
            return false;
        }

        if (!empty($user['is_platform_admin']) && in_array($capability, Capabilities::MAP['platform_admin'], true)) {
            return true;
        }

        if ($accountId === null) {
            return false;
        }

        $roleKey = self::roleKeyFor((int) $user['id'], $accountId);
        if ($roleKey === null) {
            return false;
        }

        return in_array($capability, Capabilities::MAP[$roleKey] ?? [], true);
    }

    private static function roleKeyFor(int $userId, int $accountId): ?string
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT r.key FROM account_user au
             JOIN roles r ON r.id = au.role_id
             WHERE au.user_id = ? AND au.account_id = ? AND au.status = "active"
             LIMIT 1'
        );
        $stmt->execute([$userId, $accountId]);
        $key = $stmt->fetchColumn();

        return $key !== false ? $key : null;
    }
}
