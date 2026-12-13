<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

use DivingOS\Core\Accounts\AccountService;
use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Auth\AuthService;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Http\Request;

/**
 * WordPress is the identity provider: login, registration, password reset
 * and email are handled by WP. Each WP user gets a matching row in the
 * divingOS `users` table (plus a personal account), created on first visit
 * and linked through users.wp_user_id. A pre-existing divingOS user with
 * the same email is adopted rather than duplicated, so an imported
 * standalone database keeps its data.
 */
final class UserBridge
{
    /** AuthContext resolver: the divingOS user for the logged-in WP user, or null. */
    public static function current(?Request $request = null): ?array
    {
        if (!is_user_logged_in()) {
            return null;
        }

        return self::ensureFor(wp_get_current_user());
    }

    public static function ensureFor(\WP_User $wpUser): ?array
    {
        $pdo = Connection::pdo();
        $wpId = (int) $wpUser->ID;
        $email = strtolower(trim((string) $wpUser->user_email));
        $isAdmin = user_can($wpUser, 'manage_options');

        $stmt = $pdo->prepare('SELECT id, email, is_platform_admin, status FROM users WHERE wp_user_id = ?');
        $stmt->execute([$wpId]);
        $row = $stmt->fetch();

        if ($row === false && $email !== '') {
            // Adopt an existing, not-yet-linked divingOS user with this email.
            $stmt = $pdo->prepare('SELECT id, email, is_platform_admin, status FROM users WHERE email = ? AND wp_user_id IS NULL');
            $stmt->execute([$email]);
            $row = $stmt->fetch();
            if ($row !== false) {
                $pdo->prepare('UPDATE users SET wp_user_id = ?, updated_at = NOW() WHERE id = ?')->execute([$wpId, $row['id']]);
                AuditLogger::log('user.wp_linked', null, (int) $row['id']);
            }
        }

        if ($row === false) {
            $userId = self::provision($wpUser, $email, $isAdmin);
        } else {
            $userId = (int) $row['id'];
            self::sync($userId, $row, $email, $isAdmin);
        }

        $user = AuthService::userById($userId);
        if ($user === null || $user['status'] !== 'active') {
            return null;
        }

        return $user;
    }

    private static function provision(\WP_User $wpUser, string $email, bool $isAdmin): int
    {
        $pdo = Connection::pdo();
        $name = trim((string) ($wpUser->display_name ?: $wpUser->user_login));

        $taken = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
        $taken->execute([$email]);
        if ($taken->fetchColumn() !== false) {
            throw new AccountConflictException(
                'Your email address is already linked to another divingOS member. Ask a site administrator to resolve the duplicate.'
            );
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO users (wp_user_id, email, password_hash, name, is_platform_admin, email_verified_at, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW(), NOW())'
            )->execute([
                (int) $wpUser->ID,
                $email,
                // Never used: credentials are checked by WordPress.
                password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                $name,
                $isAdmin ? 1 : 0,
            ]);
            $userId = (int) $pdo->lastInsertId();

            AccountService::createPersonalAccount($userId, $name);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        AuditLogger::log('user.registered', null, $userId);

        return $userId;
    }

    /** Keep email in step with WordPress; promote WP administrators to platform admin (never demotes). */
    private static function sync(int $userId, array $row, string $email, bool $isAdmin): void
    {
        $pdo = Connection::pdo();

        if ($email !== '' && $row['email'] !== $email) {
            $taken = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
            $taken->execute([$email, $userId]);
            if ($taken->fetchColumn() === false) {
                $pdo->prepare('UPDATE users SET email = ?, updated_at = NOW() WHERE id = ?')->execute([$email, $userId]);
            }
        }

        if ($isAdmin && !(bool) $row['is_platform_admin']) {
            $pdo->prepare('UPDATE users SET is_platform_admin = 1, updated_at = NOW() WHERE id = ?')->execute([$userId]);
        }
    }

    /** A deleted WP user can no longer sign in; their divingOS data is kept but the user is disabled. */
    public static function onWpUserDeleted(int $wpUserId): void
    {
        try {
            Connection::pdo()
                ->prepare("UPDATE users SET status = 'disabled', wp_user_id = NULL, updated_at = NOW() WHERE wp_user_id = ?")
                ->execute([$wpUserId]);
        } catch (\Throwable $e) {
            error_log('[divingos] could not disable user for deleted WP user ' . $wpUserId . ': ' . $e->getMessage());
        }
    }
}
