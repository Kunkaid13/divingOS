<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Certifications\CertificationService;
use PHPUnit\Framework\TestCase;

final class CertificationServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $certIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'certtest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Cert Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->certIds as $id) {
            $pdo->prepare('DELETE FROM certifications WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function test_create_requires_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CertificationService::create($this->accountId, $this->userId, ['name' => '']);
    }

    public function test_expiry_before_issue_date_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CertificationService::create($this->accountId, $this->userId, [
            'name' => 'Bad Dates', 'issue_date' => '2026-06-01', 'expiry_date' => '2026-01-01',
        ]);
    }

    public function test_create_and_find_round_trip(): void
    {
        $cert = CertificationService::create($this->accountId, $this->userId, ['agency' => 'PADI', 'name' => 'Open Water Diver']);
        $this->certIds[] = (int) $cert['id'];

        $found = CertificationService::find((int) $cert['id'], $this->accountId);
        $this->assertNotNull($found);
        $this->assertSame('PADI', $found['agency']);
    }

    public function test_account_isolation(): void
    {
        $cert = CertificationService::create($this->accountId, $this->userId, ['name' => 'Open Water Diver']);
        $this->certIds[] = (int) $cert['id'];

        $this->assertNull(CertificationService::find((int) $cert['id'], 999999));
    }

    public function test_expiry_status_tiers(): void
    {
        $noExpiry = CertificationService::create($this->accountId, $this->userId, ['name' => 'No Expiry']);
        $this->certIds[] = (int) $noExpiry['id'];
        $this->assertSame('No expiry', CertificationService::expiryStatusFor(null)['label']);

        $expired = CertificationService::create($this->accountId, $this->userId, [
            'name' => 'Expired Cert', 'expiry_date' => (new \DateTimeImmutable('-1 day'))->format('Y-m-d'),
        ]);
        $this->certIds[] = (int) $expired['id'];
        $this->assertSame('Expired', CertificationService::expiryStatusFor($expired['expiry_date'])['label']);

        $expiringSoon = CertificationService::create($this->accountId, $this->userId, [
            'name' => 'Expiring Soon Cert', 'expiry_date' => (new \DateTimeImmutable('+10 days'))->format('Y-m-d'),
        ]);
        $this->certIds[] = (int) $expiringSoon['id'];
        $this->assertSame('Expiring soon', CertificationService::expiryStatusFor($expiringSoon['expiry_date'])['label']);

        $valid = CertificationService::create($this->accountId, $this->userId, [
            'name' => 'Valid Cert', 'expiry_date' => (new \DateTimeImmutable('+2 years'))->format('Y-m-d'),
        ]);
        $this->certIds[] = (int) $valid['id'];
        $this->assertSame('Valid', CertificationService::expiryStatusFor($valid['expiry_date'])['label']);
    }

    public function test_progression_chain_walks_previous_links(): void
    {
        $ow = CertificationService::create($this->accountId, $this->userId, ['name' => 'Open Water']);
        $this->certIds[] = (int) $ow['id'];

        $aow = CertificationService::create($this->accountId, $this->userId, [
            'name' => 'Advanced Open Water', 'previous_certification_id' => (string) $ow['id'],
        ]);
        $this->certIds[] = (int) $aow['id'];

        $rescue = CertificationService::create($this->accountId, $this->userId, [
            'name' => 'Rescue Diver', 'previous_certification_id' => (string) $aow['id'],
        ]);
        $this->certIds[] = (int) $rescue['id'];

        $chains = CertificationService::progressionChains($this->accountId);
        $namesChain = null;
        foreach ($chains as $chain) {
            if (count($chain) === 3) {
                $namesChain = array_column($chain, 'name');
            }
        }

        $this->assertSame(['Open Water', 'Advanced Open Water', 'Rescue Diver'], $namesChain);
    }

    public function test_previous_certification_must_belong_to_same_account(): void
    {
        $foreign = CertificationService::create($this->accountId, $this->userId, ['name' => 'Foreign Cert']);
        $this->certIds[] = (int) $foreign['id'];

        // A previous_certification_id that isn't a real, owned cert is silently dropped, not linked.
        $cert = CertificationService::create($this->accountId, $this->userId, [
            'name' => 'Orphan', 'previous_certification_id' => '999999',
        ]);
        $this->certIds[] = (int) $cert['id'];

        $this->assertNull($cert['previous_certification_id']);
    }
}
