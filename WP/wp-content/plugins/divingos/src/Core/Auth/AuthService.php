<?php

declare(strict_types=1);

namespace DivingOS\Core\Auth;

use DivingOS\Core\Accounts\AccountService;
use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Mail\Mailer;
use DivingOS\Core\Support\Config;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use PDO;

/**
 * Registration, login/logout, password reset, email verification, and JWT
 * issuance (brief §4). Session auth is used by the web app; the same
 * login() call also returns a JWT so JS fetch() calls (and, later, Android)
 * can authenticate against /api/v1 without a cookie.
 */
final class AuthService
{
    public static function register(string $email, string $password, string $name): array
    {
        $email = strtolower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new AuthException('Please enter a valid email address.');
        }
        if (strlen($password) < 8) {
            throw new AuthException('Password must be at least 8 characters.');
        }
        if (trim($name) === '') {
            throw new AuthException('Please enter your name.');
        }

        $pdo = Connection::pdo();

        $existing = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $existing->execute([$email]);
        if ($existing->fetchColumn() !== false) {
            throw new AuthException('An account with that email already exists.');
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())'
            );
            $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT), trim($name)]);
            $userId = (int) $pdo->lastInsertId();

            AccountService::createPersonalAccount($userId, trim($name));

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        AuditLogger::log('user.registered', null, $userId);
        self::sendEmailVerification($userId, $email);

        return self::findUser($userId);
    }

    /** @return string the plaintext token (also emailed) — returned so callers/tests can act on it without re-deriving it from the stored hash. */
    public static function sendEmailVerification(int $userId, string $email): string
    {
        $token = bin2hex(random_bytes(32));
        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO email_verifications (user_id, token_hash, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())'
        );
        $stmt->execute([$userId, hash('sha256', $token)]);

        $link = app_url('verify-email?token=' . $token);
        Mailer::driver()->send(
            $email,
            'Verify your divingOS email',
            "Welcome to divingOS! Verify your email by visiting:\n{$link}\n\nThis link expires in 24 hours."
        );

        return $token;
    }

    /**
     * Re-sends a verification email for an already-registered, not-yet-
     * verified account. Silently no-ops for an unknown email or an already-
     * verified one — same "don't reveal whether the address exists/its
     * state" precedent as requestPasswordReset() below.
     */
    public static function resendVerification(string $email): void
    {
        $email = strtolower(trim($email));
        $pdo = Connection::pdo();
        $stmt = $pdo->prepare('SELECT id, email_verified_at FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user === false || $user['email_verified_at'] !== null) {
            return;
        }

        self::sendEmailVerification((int) $user['id'], $email);
    }

    public static function verifyEmailToken(string $token): void
    {
        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'SELECT id, user_id FROM email_verifications WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()'
        );
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new AuthException('This verification link is invalid or has expired.');
        }

        $pdo->prepare('UPDATE email_verifications SET used_at = NOW() WHERE id = ?')->execute([$row['id']]);
        $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ?')->execute([$row['user_id']]);

        AuditLogger::log('user.email_verified', null, (int) $row['user_id']);
    }

    /** @return array{user: array, token: string} */
    public static function login(string $email, string $password): array
    {
        $email = strtolower(trim($email));
        $pdo = Connection::pdo();

        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            throw new AuthException('Incorrect email or password.');
        }
        if ($user['status'] !== 'active') {
            throw new AuthException('This account is not active.');
        }
        if ($user['email_verified_at'] === null) {
            throw new UnverifiedEmailException('Please verify your email before logging in.');
        }

        // Guarded: AuthApiController and CLI/test contexts call login() without
        // an active web session, only for the JWT half of the result.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
        }

        AuditLogger::log('user.login', null, (int) $user['id']);

        unset($user['password_hash']);

        return [
            'user' => $user,
            'token' => self::issueJwt((int) $user['id']),
        ];
    }

    public static function logout(?int $userId): void
    {
        AuditLogger::log('user.logout', null, $userId);
        $_SESSION = [];
        session_destroy();
    }

    public static function requestPasswordReset(string $email): void
    {
        $email = strtolower(trim($email));
        $pdo = Connection::pdo();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $userId = $stmt->fetchColumn();

        // Don't reveal whether the address exists.
        if ($userId === false) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $pdo->prepare(
            'INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())'
        )->execute([$userId, hash('sha256', $token)]);

        $link = app_url('reset-password?token=' . $token);
        Mailer::driver()->send(
            $email,
            'Reset your divingOS password',
            "Reset your password by visiting:\n{$link}\n\nThis link expires in 1 hour. If you didn't request this, ignore this email."
        );

        AuditLogger::log('user.password_reset_requested', null, (int) $userId);
    }

    public static function resetPassword(string $token, string $newPassword): void
    {
        if (strlen($newPassword) < 8) {
            throw new AuthException('Password must be at least 8 characters.');
        }

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'SELECT id, user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()'
        );
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new AuthException('This reset link is invalid or has expired.');
        }

        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $row['user_id']]);
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([$row['id']]);

        AuditLogger::log('user.password_reset', null, (int) $row['user_id']);
    }

    public static function issueJwt(int $userId): string
    {
        $now = time();
        $ttl = (int) Config::get('app.jwt_ttl_minutes', 120) * 60;

        $payload = [
            'sub' => $userId,
            'iat' => $now,
            'exp' => $now + $ttl,
        ];

        return JWT::encode($payload, (string) Config::get('app.jwt_secret'), 'HS256');
    }

    public static function userFromJwt(string $token): ?array
    {
        try {
            $payload = JWT::decode($token, new Key((string) Config::get('app.jwt_secret'), 'HS256'));
        } catch (\Throwable) {
            return null;
        }

        return self::findUser((int) $payload->sub);
    }

    public static function userFromSession(): ?array
    {
        $userId = $_SESSION['user_id'] ?? null;

        return is_int($userId) ? self::findUser($userId) : null;
    }

    /** Public lookup (password hash stripped) for host-platform auth bridges. */
    public static function userById(int $userId): ?array
    {
        return self::findUser($userId);
    }

    private static function findUser(int $userId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            return null;
        }

        unset($user['password_hash']);
        $user['is_platform_admin'] = (bool) $user['is_platform_admin'];

        return $user;
    }
}
