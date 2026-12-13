<?php

declare(strict_types=1);

namespace DivingOS\Modules\Media;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Media\StorageService;
use DivingOS\Core\Search\SearchService;
use DivingOS\Core\Support\Config;
use PDO;

/**
 * Media module (brief §14). Files are validated by real MIME sniffing and
 * streamed to storage/media/ (never the database — only metadata lives in
 * the `media` table, built in Stage 1). Every read is scoped by
 * account_id, same as every other module.
 */
final class MediaService
{
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
        'application/pdf' => 'pdf',
    ];

    /**
     * @param array $files Normalized entries from Request::files() — each ['name','type','tmp_name','error','size']
     * @return array{created: array, errors: array<int, string>}
     */
    public static function upload(int $accountId, int $userId, array $files, ?string $entityType, ?int $entityId): array
    {
        $created = [];
        $errors = [];

        foreach ($files as $file) {
            try {
                $created[] = self::storeOne($accountId, $userId, $file, $entityType, $entityId);
            } catch (\InvalidArgumentException $e) {
                $errors[] = "{$file['name']}: {$e->getMessage()}";
            }
        }

        return ['created' => $created, 'errors' => $errors];
    }

    private static function storeOne(int $accountId, int $userId, array $file, ?string $entityType, ?int $entityId): array
    {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('Upload failed (error code ' . $file['error'] . ').');
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new \InvalidArgumentException('Invalid upload.');
        }

        $maxBytes = (int) Config::get('media.max_upload_mb', 25) * 1024 * 1024;
        if ($file['size'] > $maxBytes) {
            throw new \InvalidArgumentException('File is larger than the ' . Config::get('media.max_upload_mb') . 'MB limit.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $allowed = Config::get('media.allowed_mime_types', []);
        if (!isset($allowed[$mimeType])) {
            throw new \InvalidArgumentException("File type \"{$mimeType}\" isn't supported.");
        }
        $category = $allowed[$mimeType];
        $extension = self::EXTENSIONS[$mimeType] ?? 'bin';

        $uuid = self::uuid();
        $path = sprintf('%d/%s/%s.%s', $accountId, date('Y/m'), $uuid, $extension);

        $storage = new StorageService();
        $storage->putFromLocalFile($path, $file['tmp_name']);

        $meta = ['category' => $category];
        if ($category === 'image') {
            $thumbPath = sprintf('%d/%s/%s_thumb.jpg', $accountId, date('Y/m'), $uuid);
            if (self::makeThumbnail($file['tmp_name'], $mimeType, $storage, $thumbPath)) {
                $meta['thumbnail_path'] = $thumbPath;
            }
        }

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO media (owner_user_id, account_id, entity_type, entity_id, disk, path, original_filename, mime_type, size_bytes, meta, created_at)
             VALUES (?, ?, ?, ?, \'local\', ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$userId, $accountId, $entityType, $entityId, $path, $file['name'], $mimeType, $file['size'], json_encode($meta)]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('media.uploaded', $accountId, $userId, 'media', $id, ['filename' => $file['name']]);
        SearchService::index('media', $id, $accountId, $file['name']);

        return self::find($id, $accountId);
    }

    private static function makeThumbnail(string $tmpPath, string $mimeType, StorageService $storage, string $thumbPath): bool
    {
        $source = match ($mimeType) {
            'image/jpeg' => @imagecreatefromjpeg($tmpPath),
            'image/png' => @imagecreatefrompng($tmpPath),
            'image/gif' => @imagecreatefromgif($tmpPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
            default => false,
        };
        if ($source === false) {
            return false;
        }

        $maxPx = (int) Config::get('media.thumbnail_max_px', 400);
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1.0, $maxPx / max($width, $height));
        $thumbWidth = max(1, (int) round($width * $scale));
        $thumbHeight = max(1, (int) round($height * $scale));

        $thumb = imagecreatetruecolor($thumbWidth, $thumbHeight);
        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $width, $height);

        ob_start();
        imagejpeg($thumb, null, 82);
        $bytes = ob_get_clean();

        imagedestroy($source);
        imagedestroy($thumb);

        if ($bytes === false || $bytes === '') {
            return false;
        }

        $storage->put($thumbPath, $bytes);

        return true;
    }

    /**
     * Stores a server-generated PNG (e.g. a canvas-drawn dive-log signature)
     * as an ordinary media row — same storage/streaming/deletion path as an
     * uploaded photo, just skipping the upload-specific checks (there's no
     * $_FILES entry to validate) since the bytes already live in memory.
     */
    public static function storeGeneratedPng(int $accountId, int $userId, string $pngBinary, string $originalFilename, string $entityType, int $entityId): array
    {
        $uuid = self::uuid();
        $path = sprintf('%d/%s/%s.png', $accountId, date('Y/m'), $uuid);

        (new StorageService())->put($path, $pngBinary);

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO media (owner_user_id, account_id, entity_type, entity_id, disk, path, original_filename, mime_type, size_bytes, meta, created_at)
             VALUES (?, ?, ?, ?, \'local\', ?, ?, \'image/png\', ?, ?, NOW())'
        );
        $stmt->execute([$userId, $accountId, $entityType, $entityId, $path, $originalFilename, strlen($pngBinary), json_encode(['category' => 'image', 'generated' => true])]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('media.uploaded', $accountId, $userId, 'media', $id, ['filename' => $originalFilename]);

        return self::find($id, $accountId);
    }

    public static function listForAccount(int $accountId, ?string $entityType = null, ?int $entityId = null, int $limit = 60, int $offset = 0): array
    {
        $sql = 'SELECT * FROM media WHERE account_id = ?';
        $params = [$accountId];

        if ($entityType !== null) {
            $sql .= ' AND entity_type = ?';
            $params[] = $entityType;
            if ($entityId !== null) {
                $sql .= ' AND entity_id = ?';
                $params[] = $entityId;
            }
        }

        $sql .= ' ORDER BY id DESC LIMIT ? OFFSET ?';
        $params[] = $limit;
        $params[] = $offset;

        $stmt = Connection::pdo()->prepare($sql);
        foreach ($params as $i => $value) {
            $stmt->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * First uploaded image for each of the given entities, as
     * [entityId => mediaId], so list pages can show a cover photo per card
     * with one query. Entities without a photo are simply absent.
     *
     * @param int[] $entityIds
     * @return array<int, int>
     */
    public static function coverImages(int $accountId, string $entityType, array $entityIds): array
    {
        $entityIds = array_values(array_unique(array_map('intval', $entityIds)));
        if ($entityIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($entityIds), '?'));
        $stmt = Connection::pdo()->prepare(
            "SELECT entity_id, MIN(id) AS media_id FROM media
             WHERE account_id = ? AND entity_type = ? AND mime_type LIKE 'image/%' AND entity_id IN ($placeholders)
             GROUP BY entity_id"
        );
        $stmt->execute(array_merge([$accountId, $entityType], $entityIds));

        $covers = [];
        foreach ($stmt->fetchAll() as $row) {
            $covers[(int) $row['entity_id']] = (int) $row['media_id'];
        }

        return $covers;
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM media WHERE id = ? AND account_id = ?');
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function delete(int $id, int $accountId, int $userId): bool
    {
        $media = self::find($id, $accountId);
        if ($media === null) {
            return false;
        }

        $storage = new StorageService();
        if ($storage->exists($media['path'])) {
            $storage->delete($media['path']);
        }

        $meta = $media['meta'] ? json_decode($media['meta'], true) : [];
        if (!empty($meta['thumbnail_path']) && $storage->exists($meta['thumbnail_path'])) {
            $storage->delete($meta['thumbnail_path']);
        }

        Connection::pdo()->prepare('DELETE FROM media WHERE id = ? AND account_id = ?')->execute([$id, $accountId]);

        AuditLogger::log('media.deleted', $accountId, $userId, 'media', $id);
        SearchService::remove('media', $id);

        return true;
    }

    public static function storageUsedBytes(int $accountId): int
    {
        $stmt = Connection::pdo()->prepare('SELECT COALESCE(SUM(size_bytes), 0) FROM media WHERE account_id = ?');
        $stmt->execute([$accountId]);

        return (int) $stmt->fetchColumn();
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
