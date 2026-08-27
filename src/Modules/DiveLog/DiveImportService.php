<?php

declare(strict_types=1);

namespace DivingOS\Modules\DiveLog;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveSites\DiveSiteService;
use DivingOS\Modules\Media\MediaService;
use DivingOS\Services\Import\DiveMateImportAdapter;
use DivingOS\Services\Import\ImportAdapterInterface;

/**
 * Dive-computer/logbook-app import (brief §23) — orchestrates an
 * ImportAdapterInterface's normalized output into the standard dive model.
 * Two-step: upload() parses and stages everything as a `pending`
 * dive_computer_raw_imports row (nothing written to dives/dive_sites yet,
 * so the account owner can review counts/dates before committing 80+
 * dives at once); commit() does the real writes. Re-running commit() on
 * the same export (or uploading it twice) is safe — dives/sites are
 * matched by the source app's own UUID and skipped, never duplicated.
 */
final class DiveImportService
{
    private const MAX_ZIP_BYTES = 50 * 1024 * 1024;

    /** @return ImportAdapterInterface[] */
    private static function adapters(): array
    {
        return [new DiveMateImportAdapter()];
    }

    /**
     * @param array $file A Request::files() entry: ['name','type','tmp_name','error','size']
     */
    public static function upload(int $accountId, int $userId, array $file): array
    {
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new \InvalidArgumentException('Upload failed.');
        }
        if ($file['size'] > self::MAX_ZIP_BYTES) {
            throw new \InvalidArgumentException('File is larger than the 50MB limit.');
        }

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            "INSERT INTO dive_computer_raw_imports (account_id, user_id, status, created_at) VALUES (?, ?, 'pending', NOW())"
        );
        $stmt->execute([$accountId, $userId]);
        $importId = (int) $pdo->lastInsertId();

        $extractDir = self::importDir($importId);
        self::extractUpload($file, $extractDir);

        $adapter = self::resolveAdapter($extractDir);
        if ($adapter === null) {
            self::deleteDir($extractDir);
            Connection::pdo()->prepare('DELETE FROM dive_computer_raw_imports WHERE id = ?')->execute([$importId]);
            throw new \InvalidArgumentException("This doesn't look like a supported export format.");
        }

        $parsed = $adapter->parse($extractDir);

        $pdo->prepare('UPDATE dive_computer_raw_imports SET device_manufacturer = ?, raw_data = ? WHERE id = ?')
            ->execute([$adapter->deviceLabel(), json_encode($parsed), $importId]);

        AuditLogger::log('dive_import.uploaded', $accountId, $userId, 'dive_computer_raw_import', $importId, ['device' => $adapter->deviceLabel(), 'dive_count' => count($parsed['dives'])]);

        return self::find($importId, $accountId);
    }

    public static function find(int $importId, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM dive_computer_raw_imports WHERE id = ? AND account_id = ?');
        $stmt->execute([$importId, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Summary + a sample of dives for the review screen — no DB writes. */
    public static function preview(int $importId, int $accountId): ?array
    {
        $import = self::find($importId, $accountId);
        if ($import === null || $import['raw_data'] === null) {
            return null;
        }
        $parsed = json_decode($import['raw_data'], true);

        $dates = array_column($parsed['dives'], 'dive_date');
        sort($dates);

        $sampleDives = array_map(static function (array $d) use ($parsed) {
            $d['site_name'] = $d['site_key'] !== null ? ($parsed['sites'][$d['site_key']]['name'] ?? null) : null;

            return $d;
        }, array_slice($parsed['dives'], -10));

        return [
            'import' => $import,
            'dive_count' => count($parsed['dives']),
            'site_count' => count($parsed['sites']),
            'signature_count' => count(array_filter($parsed['dives'], static fn ($d) => $d['signature_file'] !== null)),
            'date_range' => $dates !== [] ? [$dates[0], $dates[count($dates) - 1]] : null,
            'sample_dives' => $sampleDives,
        ];
    }

    /** @return array{sites_created: int, dives_created: int, dives_skipped: int, signatures_attached: int, photos_attached: int} */
    public static function commit(int $importId, int $accountId, int $userId): array
    {
        $import = self::find($importId, $accountId);
        if ($import === null || $import['raw_data'] === null) {
            throw new \InvalidArgumentException('Import not found or not yet parsed.');
        }
        if ($import['status'] !== 'pending') {
            throw new \InvalidArgumentException('This import was already processed.');
        }

        $parsed = json_decode($import['raw_data'], true);
        $extractDir = self::importDir($importId);

        $result = ['sites_created' => 0, 'dives_created' => 0, 'dives_skipped' => 0, 'signatures_attached' => 0, 'photos_attached' => 0];
        $siteIdByKey = self::resolveSites($accountId, $userId, $parsed['sites'], $result);

        foreach ($parsed['dives'] as $diveData) {
            if (self::diveAlreadyImported($accountId, $diveData['external_uuid'])) {
                $result['dives_skipped']++;
                continue;
            }

            $diveId = self::createDive($accountId, $userId, $importId, $diveData, $siteIdByKey);
            $result['dives_created']++;

            if ($diveData['signature_file'] === null) {
                continue;
            }
            $imagePath = $extractDir . '/' . $diveData['signature_file'];
            if (!is_file($imagePath)) {
                continue;
            }
            $imageBytes = file_get_contents($imagePath);

            if ($diveData['signature_role'] !== null && $diveData['signature_signer_name'] !== null) {
                DiveSignatureService::save(
                    $diveId,
                    $accountId,
                    $userId,
                    $diveData['signature_role'],
                    $diveData['signature_signer_name'],
                    'data:image/png;base64,' . base64_encode($imageBytes)
                );
                $result['signatures_attached']++;
            } else {
                // No confidently-attributable buddy/dive-master name — keep the image as a regular dive photo rather than guess who signed.
                MediaService::storeGeneratedPng($accountId, $userId, $imageBytes, $diveData['signature_file'], 'dive', $diveId);
                $result['photos_attached']++;
            }
        }

        Connection::pdo()->prepare("UPDATE dive_computer_raw_imports SET status = 'normalised' WHERE id = ?")->execute([$importId]);
        AuditLogger::log('dive_import.committed', $accountId, $userId, 'dive_computer_raw_import', $importId, $result);
        self::deleteDir($extractDir);

        return $result;
    }

    public static function cancel(int $importId, int $accountId): bool
    {
        $import = self::find($importId, $accountId);
        if ($import === null) {
            return false;
        }

        Connection::pdo()->prepare("UPDATE dive_computer_raw_imports SET status = 'rejected' WHERE id = ?")->execute([$importId]);
        self::deleteDir(self::importDir($importId));

        return true;
    }

    /** @return array<string, int> site_key => dive_sites.id */
    private static function resolveSites(int $accountId, int $userId, array $sites, array &$result): array
    {
        $byKey = [];
        foreach ($sites as $key => $siteData) {
            $existingId = self::findSiteByExternalUuid($accountId, $siteData['external_uuid']);
            if ($existingId !== null) {
                $byKey[$key] = $existingId;
                continue;
            }

            $site = DiveSiteService::create($accountId, $userId, [
                'name' => $siteData['name'],
                'country' => $siteData['country'],
                'region' => $siteData['region'],
                'latitude' => $siteData['latitude'],
                'longitude' => $siteData['longitude'],
                'water_body_type' => $siteData['water_body_type'],
            ], 'metric');

            if ($siteData['external_uuid'] !== null) {
                Connection::pdo()->prepare('UPDATE dive_sites SET external_uuid = ? WHERE id = ?')->execute([$siteData['external_uuid'], $site['id']]);
            }

            $byKey[$key] = (int) $site['id'];
            $result['sites_created']++;
        }

        return $byKey;
    }

    private static function findSiteByExternalUuid(int $accountId, ?string $externalUuid): ?int
    {
        if ($externalUuid === null) {
            return null;
        }
        $stmt = Connection::pdo()->prepare('SELECT id FROM dive_sites WHERE account_id = ? AND external_uuid = ?');
        $stmt->execute([$accountId, $externalUuid]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    private static function diveAlreadyImported(int $accountId, string $externalUuid): bool
    {
        $stmt = Connection::pdo()->prepare('SELECT 1 FROM dives WHERE account_id = ? AND external_uuid = ?');
        $stmt->execute([$accountId, $externalUuid]);

        return $stmt->fetchColumn() !== false;
    }

    private static function diveNumberTaken(int $accountId, int $diveNumber): bool
    {
        $stmt = Connection::pdo()->prepare('SELECT 1 FROM dives WHERE account_id = ? AND dive_number = ?');
        $stmt->execute([$accountId, $diveNumber]);

        return $stmt->fetchColumn() !== false;
    }

    private static function createDive(int $accountId, int $userId, int $importId, array $d, array $siteIdByKey): int
    {
        $siteId = $d['site_key'] !== null ? ($siteIdByKey[$d['site_key']] ?? null) : null;
        $siteName = $siteId !== null ? DiveSiteService::find($siteId, $accountId)['name'] : 'Imported dive (site unknown)';

        // The source app's own dive numbering can collide with a number
        // already used in this account (e.g. a dive logged manually before
        // the import) — `dives` has a real unique (account_id, dive_number)
        // constraint. Rather than fail the whole import or invent a number
        // that wouldn't match the diver's actual logbook, a colliding
        // number is simply left unset; the dive itself still imports.
        $diveNumber = $d['dive_number'] !== null && self::diveNumberTaken($accountId, $d['dive_number']) ? null : $d['dive_number'];

        // 'metric' measurement system means DiveService's unit conversion is a pass-through — the parsed values are already metric.
        $dive = DiveService::create($accountId, $userId, [
            'dive_number' => $diveNumber,
            'dive_date' => $d['dive_date'],
            'start_time' => $d['start_time'],
            'duration_minutes' => $d['duration_minutes'],
            'max_depth' => $d['max_depth_m'],
            'avg_depth' => $d['avg_depth_m'],
            'dive_site_id' => $siteId,
            'dive_site_name' => $siteName,
            'buddy' => $d['buddy'],
            'dive_master' => $d['dive_master'],
            'water_temp' => $d['water_temp_c'],
            'air_temp' => $d['air_temp_c'],
            'start_pressure' => $d['start_pressure_bar'],
            'end_pressure' => $d['end_pressure_bar'],
            'cylinder_size' => $d['cylinder_size'],
            'cylinder_unit' => $d['cylinder_unit'],
            'notes' => $d['notes'],
        ], 'metric');

        Connection::pdo()
            ->prepare("UPDATE dives SET external_uuid = ?, source = 'computer_import', raw_import_id = ? WHERE id = ?")
            ->execute([$d['external_uuid'], $importId, $dive['id']]);

        return (int) $dive['id'];
    }

    private static function resolveAdapter(string $extractDir): ?ImportAdapterInterface
    {
        foreach (self::adapters() as $adapter) {
            if ($adapter->supports($extractDir)) {
                return $adapter;
            }
        }

        return null;
    }

    private static function extractUpload(array $file, string $extractDir): void
    {
        self::deleteDir($extractDir);
        mkdir($extractDir, 0775, true);

        $isZip = strtolower((string) pathinfo($file['name'], PATHINFO_EXTENSION)) === 'zip';
        if (!$isZip) {
            copy($file['tmp_name'], $extractDir . '/' . basename($file['name']));
            return;
        }

        $zip = new \ZipArchive();
        if ($zip->open($file['tmp_name']) !== true) {
            throw new \InvalidArgumentException('Could not read this zip file.');
        }
        $zip->extractTo($extractDir);
        $zip->close();
    }

    private static function importDir(int $importId): string
    {
        return dirname(__DIR__, 3) . '/storage/imports/' . $importId;
    }

    private static function deleteDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? self::deleteDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
