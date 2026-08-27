<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\DiveLog\DiveSignatureService;
use DivingOS\Modules\Media\MediaService;
use PHPUnit\Framework\TestCase;

final class DiveSignatureServiceTest extends TestCase
{
    // A real, tiny, valid 1x1 transparent PNG — enough for decodeDataUrl() to accept and store.
    private const PNG_DATA_URL = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    private ?int $accountId = null;
    private ?int $userId = null;
    private ?int $diveId = null;

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'sigtest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Signature Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();

        $dive = DiveService::create($this->accountId, $this->userId, [
            'dive_date' => '2026-01-01', 'dive_site_name' => 'Signature Test Site',
        ], 'metric');
        $this->diveId = (int) $dive['id'];
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        // MediaService::delete() (not a raw SQL DELETE) so the on-disk PNG is cleaned up too, not just the row.
        $stmt = $pdo->prepare('SELECT media_id FROM dive_signatures WHERE dive_id = ? AND media_id IS NOT NULL');
        $stmt->execute([$this->diveId]);
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $mediaId) {
            MediaService::delete((int) $mediaId, $this->accountId, $this->userId);
        }
        $pdo->prepare('DELETE FROM dive_signatures WHERE dive_id = ?')->execute([$this->diveId]);
        $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$this->diveId]);
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function test_save_creates_a_signature_with_a_backing_media_row(): void
    {
        $signature = DiveSignatureService::save($this->diveId, $this->accountId, $this->userId, 'buddy', 'Alex Peer', self::PNG_DATA_URL);

        $this->assertSame('Alex Peer', $signature['signer_name']);
        $this->assertNotNull($signature['media_id']);

        $stmt = Connection::pdo()->prepare('SELECT COUNT(*) FROM media WHERE id = ?');
        $stmt->execute([$signature['media_id']]);
        $this->assertSame(1, (int) $stmt->fetchColumn());
    }

    public function test_listForDive_keys_results_by_role(): void
    {
        DiveSignatureService::save($this->diveId, $this->accountId, $this->userId, 'buddy', 'Alex Peer', self::PNG_DATA_URL);
        DiveSignatureService::save($this->diveId, $this->accountId, $this->userId, 'dive_master', 'Sam Instructor', self::PNG_DATA_URL);

        $signatures = DiveSignatureService::listForDive($this->diveId, $this->accountId);

        $this->assertSame('Alex Peer', $signatures['buddy']['signer_name']);
        $this->assertSame('Sam Instructor', $signatures['dive_master']['signer_name']);
    }

    public function test_rejects_unknown_role(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DiveSignatureService::save($this->diveId, $this->accountId, $this->userId, 'instructor', 'Someone', self::PNG_DATA_URL);
    }

    public function test_rejects_empty_signer_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DiveSignatureService::save($this->diveId, $this->accountId, $this->userId, 'buddy', '  ', self::PNG_DATA_URL);
    }

    public function test_rejects_invalid_image_data(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DiveSignatureService::save($this->diveId, $this->accountId, $this->userId, 'buddy', 'Alex Peer', 'not-a-data-url');
    }

    public function test_rejects_dive_from_another_account(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DiveSignatureService::save($this->diveId, 999999, $this->userId, 'buddy', 'Alex Peer', self::PNG_DATA_URL);
    }

    public function test_resigning_replaces_the_previous_signature_and_media(): void
    {
        $first = DiveSignatureService::save($this->diveId, $this->accountId, $this->userId, 'buddy', 'Alex Peer', self::PNG_DATA_URL);
        $firstMediaId = $first['media_id'];

        $second = DiveSignatureService::save($this->diveId, $this->accountId, $this->userId, 'buddy', 'Alex Peer Jr', self::PNG_DATA_URL);

        $this->assertSame('Alex Peer Jr', $second['signer_name']);
        $this->assertNotSame($firstMediaId, $second['media_id']);

        // Only one row for this dive+role — replaced, not duplicated.
        $stmt = Connection::pdo()->prepare('SELECT COUNT(*) FROM dive_signatures WHERE dive_id = ? AND role = ?');
        $stmt->execute([$this->diveId, 'buddy']);
        $this->assertSame(1, (int) $stmt->fetchColumn());

        // The old media row is gone, not orphaned.
        $stmt = Connection::pdo()->prepare('SELECT COUNT(*) FROM media WHERE id = ?');
        $stmt->execute([$firstMediaId]);
        $this->assertSame(0, (int) $stmt->fetchColumn());
    }

    public function test_delete_removes_signature_and_its_media(): void
    {
        $signature = DiveSignatureService::save($this->diveId, $this->accountId, $this->userId, 'buddy', 'Alex Peer', self::PNG_DATA_URL);
        $mediaId = $signature['media_id'];

        $this->assertTrue(DiveSignatureService::delete($this->diveId, $this->accountId, $this->userId, 'buddy'));

        $signatures = DiveSignatureService::listForDive($this->diveId, $this->accountId);
        $this->assertArrayNotHasKey('buddy', $signatures);

        $stmt = Connection::pdo()->prepare('SELECT COUNT(*) FROM media WHERE id = ?');
        $stmt->execute([$mediaId]);
        $this->assertSame(0, (int) $stmt->fetchColumn());
    }

    public function test_delete_returns_false_when_nothing_to_delete(): void
    {
        $this->assertFalse(DiveSignatureService::delete($this->diveId, $this->accountId, $this->userId, 'buddy'));
    }
}
