<?php

declare(strict_types=1);

namespace DivingOS\Core\Accounts;

use DivingOS\Core\Database\Connection;

/**
 * Accounts are the tenant boundary (brief §4): every user belongs to at
 * least one account. Stage 1 auto-creates one personal "individual" account
 * per registration so later modules can scope everything by account_id
 * from day one, even though the UI only supports one account per user for
 * now — account_user already models the many-to-many for when that changes.
 */
final class AccountService
{
    public static function createPersonalAccount(int $userId, string $userName): int
    {
        $pdo = Connection::pdo();

        $stmt = $pdo->prepare(
            "INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES (?, 'individual', ?, 'active', NOW())"
        );
        $stmt->execute(["{$userName}'s Account", $userId]);
        $accountId = (int) $pdo->lastInsertId();

        $roleStmt = $pdo->prepare('SELECT id FROM roles WHERE `key` = ?');
        $roleStmt->execute(['account_admin']);
        $roleId = $roleStmt->fetchColumn();

        $pdo->prepare(
            'INSERT INTO account_user (account_id, user_id, role_id, status, joined_at, created_at) VALUES (?, ?, ?, "active", NOW(), NOW())'
        )->execute([$accountId, $userId, $roleId]);

        return $accountId;
    }

    public static function getPrimaryAccountForUser(int $userId): ?array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT au.account_id, a.name, a.type, r.key AS role_key
             FROM account_user au
             JOIN accounts a ON a.id = au.account_id
             JOIN roles r ON r.id = au.role_id
             WHERE au.user_id = ? AND au.status = "active"
             ORDER BY au.id ASC
             LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function listAccountsForUser(int $userId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT a.id, a.name, a.type, r.key AS role_key
             FROM account_user au
             JOIN accounts a ON a.id = au.account_id
             JOIN roles r ON r.id = au.role_id
             WHERE au.user_id = ? AND au.status = "active"
             ORDER BY a.id ASC'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }
}
