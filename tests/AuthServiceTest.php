<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Accounts\AccountService;
use DivingOS\Core\Auth\AuthException;
use DivingOS\Core\Auth\AuthService;
use DivingOS\Core\Auth\UnverifiedEmailException;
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

        $token = AuthService::sendEmailVerification((int) $registered['id'], $email);
        AuthService::verifyEmailToken($token);

        $result = AuthService::login($email, 'password123');

        $this->assertSame($email, $result['user']['email']);
        $this->assertIsString($result['token']);

        $fromToken = AuthService::userFromJwt($result['token']);
        $this->assertNotNull($fromToken);
        $this->assertSame($registered['id'], $fromToken['id']);
    }

    public function test_login_rejects_unverified_email(): void
    {
        $email = $this->uniqueEmail();
        $user = AuthService::register($email, 'password123', 'Test Diver');
        $this->createdUserIds[] = (int) $user['id'];

        $this->expectException(UnverifiedEmailException::class);
        AuthService::login($email, 'password123');
    }

    public function test_wrong_password_on_unverified_account_still_reports_wrong_password(): void
    {
        // Password correctness is checked before verification status, so a
        // brute-force attempt against an unverified account can't be used to
        // discover "this account exists but isn't verified yet".
        $email = $this->uniqueEmail();
        $user = AuthService::register($email, 'password123', 'Test Diver');
        $this->createdUserIds[] = (int) $user['id'];

        try {
            AuthService::login($email, 'totally-wrong');
            $this->fail('Expected an exception.');
        } catch (UnverifiedEmailException $e) {
            $this->fail('Wrong password should be reported before unverified status.');
        } catch (AuthException $e) {
            $this->assertStringContainsString('Incorrect', $e->getMessage());
        }
    }

    public function test_verify_email_token_allows_login_and_consumes_the_token(): void
    {
        $email = $this->uniqueEmail();
        $user = AuthService::register($email, 'password123', 'Test Diver');
        $this->createdUserIds[] = (int) $user['id'];

        $token = AuthService::sendEmailVerification((int) $user['id'], $email);
        AuthService::verifyEmailToken($token);

        // Re-using the same token a second time must fail — it's already consumed.
        $this->expectException(AuthException::class);
        AuthService::verifyEmailToken($token);
    }

    public function test_resend_verification_is_silent_for_unknown_email(): void
    {
        // Must not throw or otherwise reveal whether the address exists.
        AuthService::resendVerification($this->uniqueEmail());
        $this->addToAssertionCount(1);
    }

    public function test_resend_verification_creates_a_new_token_row(): void
    {
        $email = $this->uniqueEmail();
        $user = AuthService::register($email, 'password123', 'Test Diver');
        $this->createdUserIds[] = (int) $user['id'];

        AuthService::resendVerification($email);

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare('SELECT token_hash FROM email_verifications WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$user['id']]);
        $this->assertNotFalse($stmt->fetch());
    }
}
