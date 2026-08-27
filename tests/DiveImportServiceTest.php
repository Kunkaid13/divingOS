<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveLog\DiveImportService;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\Media\MediaService;
use PHPUnit\Framework\TestCase;

/**
 * Exercises preview()/commit()/cancel() directly against a manually staged
 * dive_computer_raw_imports row — same reasoning as MediaServiceTest's
 * upload tests: is_uploaded_file() only ever returns true for a genuine
 * PHP-managed HTTP upload, so upload() itself is only tested for its
 * rejection guard; the real parsing/commit logic is tested at this layer.
 */
final class DiveImportServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private ?int $importId = null;
    private array $diveIds = [];
    private array $siteIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'importtest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Import Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        // Media::delete() (not raw SQL) so any signature/photo file this test created on disk is cleaned up too.
        foreach ($this->diveIds as $diveId) {
            $stmt = $pdo->prepare("SELECT id FROM media WHERE entity_id = ? AND entity_type IN ('dive', 'dive_signature')");
            $stmt->execute([$diveId]);
            foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $mediaId) {
                MediaService::delete((int) $mediaId, $this->accountId, $this->userId);
            }
            $pdo->prepare('DELETE FROM dive_signatures WHERE dive_id = ?')->execute([$diveId]);
        }
        foreach ($this->diveIds as $id) {
            $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$id]);
        }
        foreach ($this->siteIds as $id) {
            $pdo->prepare('DELETE FROM dive_sites WHERE id = ?')->execute([$id]);
        }
        if ($this->importId !== null) {
            $pdo->prepare('DELETE FROM dive_computer_raw_imports WHERE id = ?')->execute([$this->importId]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function test_upload_rejects_a_file_that_was_not_a_real_http_upload(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DiveImportService::upload($this->accountId, $this->userId, [
            'name' => 'export.zip', 'type' => 'application/zip', 'tmp_name' => tempnam(sys_get_temp_dir(), 'x'), 'error' => UPLOAD_ERR_OK, 'size' => 10,
        ]);
    }

    /** Stages a raw_import row exactly as upload() would, without needing a real HTTP upload. */
    private function stageImport(array $parsed, array $signatureFiles = []): int
    {
        $pdo = Connection::pdo();
        $pdo->prepare("INSERT INTO dive_computer_raw_imports (account_id, user_id, device_manufacturer, raw_data, status, created_at) VALUES (?, ?, 'DiveMate', ?, 'pending', NOW())")
            ->execute([$this->accountId, $this->userId, json_encode($parsed)]);
        $id = (int) $pdo->lastInsertId();
        $this->importId = $id;

        $dir = dirname(__DIR__) . '/storage/imports/' . $id;
        @mkdir($dir, 0775, true);
        foreach ($signatureFiles as $filename => $bytes) {
            file_put_contents($dir . '/' . $filename, $bytes);
        }

        return $id;
    }

    private function fakePng(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    }

    private function sampleParsed(): array
    {
        return [
            'sites' => ['1' => ['name' => 'Test Reef', 'country' => 'Testland', 'region' => null, 'latitude' => 1.0, 'longitude' => 2.0, 'water_body_type' => 'Ocean', 'external_uuid' => 'site-uuid-1']],
            'dives' => [
                [
                    'external_uuid' => 'dive-uuid-1', 'dive_number' => 1, 'dive_date' => '2026-01-01', 'start_time' => '09:00:00',
                    'duration_minutes' => 40, 'max_depth_m' => 18.0, 'avg_depth_m' => 12.0, 'water_temp_c' => 24.0, 'air_temp_c' => 30.0,
                    'start_pressure_bar' => 200.0, 'end_pressure_bar' => 80.0, 'cylinder_size' => 12.0, 'cylinder_unit' => 'liters',
                    'buddy' => null, 'dive_master' => 'Max', 'notes' => 'Great dive', 'computer' => 'Suunto', 'site_key' => '1',
                    'signature_file' => 'sig1.png', 'signature_role' => 'dive_master', 'signature_signer_name' => 'Max',
                ],
            ],
        ];
    }

    public function test_preview_summarises_without_writing_any_dives(): void
    {
        $importId = $this->stageImport($this->sampleParsed());

        $preview = DiveImportService::preview($importId, $this->accountId);

        $this->assertSame(1, $preview['dive_count']);
        $this->assertSame(1, $preview['site_count']);
        $this->assertSame(1, $preview['signature_count']);
        $this->assertSame('Test Reef', $preview['sample_dives'][0]['site_name']);

        $stmt = Connection::pdo()->prepare('SELECT COUNT(*) FROM dives WHERE account_id = ?');
        $stmt->execute([$this->accountId]);
        $this->assertSame(0, (int) $stmt->fetchColumn());
    }

    public function test_commit_creates_site_dive_and_signature(): void
    {
        $importId = $this->stageImport($this->sampleParsed(), ['sig1.png' => $this->fakePng()]);

        $result = DiveImportService::commit($importId, $this->accountId, $this->userId);

        $this->assertSame(1, $result['sites_created']);
        $this->assertSame(1, $result['dives_created']);
        $this->assertSame(0, $result['dives_skipped']);
        $this->assertSame(1, $result['signatures_attached']);

        $stmt = Connection::pdo()->prepare("SELECT * FROM dives WHERE account_id = ? AND external_uuid = 'dive-uuid-1'");
        $stmt->execute([$this->accountId]);
        $dive = $stmt->fetch();
        $this->diveIds[] = (int) $dive['id'];

        $this->assertSame('computer_import', $dive['source']);
        $this->assertSame('Max', $dive['dive_master']);
        $this->assertSame('18.0', $dive['max_depth_m']);

        $stmt = Connection::pdo()->prepare("SELECT id FROM dive_sites WHERE account_id = ? AND external_uuid = 'site-uuid-1'");
        $stmt->execute([$this->accountId]);
        $siteId = $stmt->fetchColumn();
        $this->assertNotFalse($siteId);
        $this->siteIds[] = (int) $siteId;
        $this->assertSame((int) $siteId, (int) $dive['dive_site_id']);

        $stmt = Connection::pdo()->prepare('SELECT role, signer_name FROM dive_signatures WHERE dive_id = ?');
        $stmt->execute([$dive['id']]);
        $sig = $stmt->fetch();
        $this->assertSame('dive_master', $sig['role']);
        $this->assertSame('Max', $sig['signer_name']);

        // Committing marks the import processed and cleans up the staged extract directory.
        $import = DiveImportService::find($importId, $this->accountId);
        $this->assertSame('normalised', $import['status']);
        $this->assertDirectoryDoesNotExist(dirname(__DIR__) . '/storage/imports/' . $importId);
    }

    public function test_committing_twice_skips_already_imported_dives(): void
    {
        $firstId = $this->stageImport($this->sampleParsed(), ['sig1.png' => $this->fakePng()]);
        DiveImportService::commit($firstId, $this->accountId, $this->userId);

        $stmt = Connection::pdo()->prepare("SELECT id, dive_site_id FROM dives WHERE account_id = ? AND external_uuid = 'dive-uuid-1'");
        $stmt->execute([$this->accountId]);
        $first = $stmt->fetch();
        $this->diveIds[] = (int) $first['id'];
        $this->siteIds[] = (int) $first['dive_site_id'];

        // Re-stage the same parsed export as a second "upload" of the same file.
        $secondId = $this->stageImport($this->sampleParsed());
        $result = DiveImportService::commit($secondId, $this->accountId, $this->userId);

        $this->assertSame(0, $result['dives_created']);
        $this->assertSame(1, $result['dives_skipped']);
        $this->assertSame(0, $result['sites_created']); // matched by external_uuid, reused not duplicated

        $stmt = Connection::pdo()->prepare("SELECT COUNT(*) FROM dives WHERE account_id = ? AND external_uuid = 'dive-uuid-1'");
        $stmt->execute([$this->accountId]);
        $this->assertSame(1, (int) $stmt->fetchColumn());
    }

    public function test_cancel_marks_rejected_and_removes_staged_files(): void
    {
        $importId = $this->stageImport($this->sampleParsed(), ['sig1.png' => $this->fakePng()]);

        $this->assertTrue(DiveImportService::cancel($importId, $this->accountId));

        $import = DiveImportService::find($importId, $this->accountId);
        $this->assertSame('rejected', $import['status']);
        $this->assertDirectoryDoesNotExist(dirname(__DIR__) . '/storage/imports/' . $importId);

        $stmt = Connection::pdo()->prepare('SELECT COUNT(*) FROM dives WHERE account_id = ?');
        $stmt->execute([$this->accountId]);
        $this->assertSame(0, (int) $stmt->fetchColumn());
    }

    public function test_dive_number_colliding_with_an_existing_dive_is_left_unset_not_fatal(): void
    {
        // A manually-logged dive already occupies dive_number 1 in this account.
        $existing = DiveService::create($this->accountId, $this->userId, [
            'dive_number' => 1, 'dive_date' => '2020-01-01', 'dive_site_name' => 'Pre-existing manual dive',
        ], 'metric');
        $this->diveIds[] = (int) $existing['id'];

        $importId = $this->stageImport($this->sampleParsed()); // sampleParsed()'s dive also uses dive_number 1
        $result = DiveImportService::commit($importId, $this->accountId, $this->userId);

        $this->assertSame(1, $result['dives_created']); // still imported, not rejected

        $stmt = Connection::pdo()->prepare("SELECT id, dive_number, dive_site_id FROM dives WHERE account_id = ? AND external_uuid = 'dive-uuid-1'");
        $stmt->execute([$this->accountId]);
        $imported = $stmt->fetch();
        $this->diveIds[] = (int) $imported['id'];
        $this->siteIds[] = (int) $imported['dive_site_id'];

        $this->assertNull($imported['dive_number']); // collided, so left unset rather than fabricated or fatal
    }

    public function test_commit_falls_back_to_a_plain_photo_when_no_signer_can_be_inferred(): void
    {
        $parsed = $this->sampleParsed();
        $parsed['dives'][0]['signature_role'] = null;
        $parsed['dives'][0]['signature_signer_name'] = null;
        $importId = $this->stageImport($parsed, ['sig1.png' => $this->fakePng()]);

        $result = DiveImportService::commit($importId, $this->accountId, $this->userId);

        $this->assertSame(0, $result['signatures_attached']);
        $this->assertSame(1, $result['photos_attached']);

        $stmt = Connection::pdo()->prepare("SELECT id, dive_site_id FROM dives WHERE account_id = ? AND external_uuid = 'dive-uuid-1'");
        $stmt->execute([$this->accountId]);
        $dive = $stmt->fetch();
        $this->diveIds[] = (int) $dive['id'];
        $this->siteIds[] = (int) $dive['dive_site_id'];

        $stmt = Connection::pdo()->prepare("SELECT COUNT(*) FROM media WHERE entity_type = 'dive' AND entity_id = ?");
        $stmt->execute([$dive['id']]);
        $this->assertSame(1, (int) $stmt->fetchColumn());
    }
}
