<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Accounts\AccountService;
use DivingOS\Core\Auth\AuthException;
use DivingOS\Core\Auth\AuthService;
use DivingOS\Core\Database\Connection;
use PHPUnit\Framework\TestCase;

/**
 * Integration test against the real dev database (config/database.php) —
 * there's no separate test DB for Stage 1. Every created user is deleted
 * in tearDown() so runs don't leave data behind.
 */
final class AuthServiceTest extends TestCase
{
    private array $createdUserIds = [];

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->createdUserIds as $userId) {
            $pdo->prepare('DELETE FROM account_user WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM accounts WHERE owner_user_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM email_verifications WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
        }
        $this->createdUserIds = [];
    }

    private function uniqueEmail(): string
    {
        return 'test+' . bin2hex(random_bytes(6)) . '@example.test';
    }

    public function test_register_creates_user_and_personal_account(): void
    {
        $user = AuthService::register($this->uniqueEmail(), 'password123', 'Test Diver');
        $this->createdUserIds[] = (int) $user['id'];

        $this->assertSame('Test Diver', $user['name']);
        $this->assertArrayNotHasKey('password_hash', $user);

        $account = AccountService::getPrimaryAccountForUser((int) $user['id']);
        $this->assertNotNull($account);
        $this->assertSame('account_admin', $account['role_key']);
    }

    public function test_register_rejects_weak_password(): void
    {
        $this->expectException(AuthException::class);
        AuthService::register($this->uniqueEmail(), 'short', 'Test Diver');
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $email = $this->uniqueEmail();
        $user = AuthService::register($email, 'password123', 'Test Diver');
        $this->createdUserIds[] = (int) $user['id'];

        $this->expectException(AuthException::class);
        AuthService::login($email, 'wrong-password');
    }

    public function test_login_succeeds_and_issues_a_verifiable_jwt(): void
    {
        $email = $this->uniqueEmail();
        $registered = AuthService::register($email, 'password123', 'Test Diver');
        $this->createdUserIds[] = (int) $registered['id'];

        $result = AuthService::login($email, 'password123');

        $this->assertSame($email, $result['user']['email']);
        $this->assertIsString($result['token']);

        $fromToken = AuthService::userFromJwt($result['token']);
        $this->assertNotNull($fromToken);
        $this->assertSame($registered['id'], $fromToken['id']);
    }
}
