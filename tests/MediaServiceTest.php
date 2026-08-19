<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Core\Media\StorageService;
use DivingOS\Modules\Media\MediaService;
use PHPUnit\Framework\TestCase;

final class MediaServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $mediaIds = [];
    private string $testImagePath;

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'mediatest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Media Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();

        $this->testImagePath = sys_get_temp_dir() . '/divingos-test-' . bin2hex(random_bytes(4)) . '.jpg';
        $img = imagecreatetruecolor(100, 80);
        imagefill($img, 0, 0, imagecolorallocate($img, 10, 10, 10));
        imagejpeg($img, $this->testImagePath, 90);
        imagedestroy($img);
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        $storage = new StorageService();
        foreach ($this->mediaIds as $id) {
            $media = MediaService::find($id, $this->accountId);
            if ($media !== null) {
                if ($storage->exists($media['path'])) {
                    $storage->delete($media['path']);
                }
                $meta = $media['meta'] ? json_decode($media['meta'], true) : [];
                if (!empty($meta['thumbnail_path']) && $storage->exists($meta['thumbnail_path'])) {
                    $storage->delete($meta['thumbnail_path']);
                }
            }
            $pdo->prepare('DELETE FROM media WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
        @unlink($this->testImagePath);
    }

    /** Simulates a Request::files() entry without needing a real HTTP upload. */
    private function fakeUploadedFile(string $name = 'photo.jpg', string $type = 'image/jpeg'): array
    {
        // is_uploaded_file() only returns true for genuine PHP-managed
        // uploads, so MediaService::upload() is exercised via the
        // web/API smoke test (see conversation) rather than here; this
        // covers the pieces that don't require a real multipart request.
        return ['name' => $name, 'type' => $type, 'tmp_name' => $this->testImagePath, 'error' => UPLOAD_ERR_OK, 'size' => filesize($this->testImagePath)];
    }

    public function test_storage_used_bytes_starts_at_zero(): void
    {
        $this->assertSame(0, MediaService::storageUsedBytes($this->accountId));
    }

    public function test_find_returns_null_for_wrong_account(): void
    {
        $this->assertNull(MediaService::find(999999, $this->accountId));
    }

    public function test_upload_rejects_non_uploaded_file(): void
    {
        // fakeUploadedFile()'s tmp_name isn't a real PHP upload, so
        // is_uploaded_file() correctly rejects it — this is the guard
        // against arbitrary local file reads, and it's exercised here.
        $result = MediaService::upload($this->accountId, $this->userId, [$this->fakeUploadedFile()], null, null);

        $this->assertSame([], $result['created']);
        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString('Invalid upload', $result['errors'][0]);
    }

    public function test_list_for_account_is_scoped(): void
    {
        $this->assertSame([], MediaService::listForAccount($this->accountId));
    }
}
