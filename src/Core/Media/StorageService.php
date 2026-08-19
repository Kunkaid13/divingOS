<?php

declare(strict_types=1);

namespace DivingOS\Core\Media;

use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;

/**
 * Skeleton only (brief §14 foundation) — wraps storage/media/ via
 * Flysystem's local adapter so the on-disk layout can move to an
 * S3-compatible adapter later without callers changing. Upload handling,
 * thumbnailing, and access-controlled streaming are built in Stage 4; this
 * just gives earlier code somewhere to put/read raw file bytes if needed.
 */
final class StorageService
{
    private Filesystem $filesystem;

    public function __construct()
    {
        $adapter = new LocalFilesystemAdapter(dirname(__DIR__, 3) . '/storage/media');
        $this->filesystem = new Filesystem($adapter);
    }

    public function put(string $path, string $contents): void
    {
        $this->filesystem->write($path, $contents);
    }

    /** Streams an uploaded (or any local) file into storage without loading it fully into memory. */
    public function putFromLocalFile(string $path, string $localFilePath): void
    {
        $stream = fopen($localFilePath, 'r');
        if ($stream === false) {
            throw new \RuntimeException("Could not open {$localFilePath} for reading.");
        }

        try {
            $this->filesystem->writeStream($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function get(string $path): string
    {
        return $this->filesystem->read($path);
    }

    public function exists(string $path): bool
    {
        return $this->filesystem->fileExists($path);
    }

    public function delete(string $path): void
    {
        $this->filesystem->delete($path);
    }
}
