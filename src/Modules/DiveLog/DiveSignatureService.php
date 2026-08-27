<?php

declare(strict_types=1);

namespace DivingOS\Modules\DiveLog;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Media\MediaService;

/**
 * Buddy / dive-master sign-off on a dive — a supervised in-person
 * attestation (the diver hands their own device to whoever is signing),
 * not a separate authenticated action, matching how most dive-computer/
 * logbook mobile apps capture this. The signature image itself is stored
 * as an ordinary `media` row (entity_type='dive_signature') so it reuses
 * the existing storage/streaming/deletion machinery unmodified — this
 * service only adds the semantic layer (which dive, which role, who,
 * when). One signature per role per dive; saving again replaces it
 * (deletes the old image), same "save is authoritative" pattern used
 * everywhere else in the app.
 */
final class DiveSignatureService
{
    public const ROLES = ['buddy', 'dive_master'];

    public static function listForDive(int $diveId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT ds.*, m.id AS image_media_id
             FROM dive_signatures ds
             LEFT JOIN media m ON m.id = ds.media_id
             WHERE ds.dive_id = ? AND ds.account_id = ?'
        );
        $stmt->execute([$diveId, $accountId]);

        $byRole = [];
        foreach ($stmt->fetchAll() as $row) {
            $byRole[$row['role']] = $row;
        }

        return $byRole;
    }

    /**
     * @param string $dataUrl a `data:image/png;base64,...` string from the signature-pad canvas
     */
    public static function save(int $diveId, int $accountId, int $userId, string $role, string $signerName, string $dataUrl): array
    {
        if (!in_array($role, self::ROLES, true)) {
            throw new \InvalidArgumentException('Unknown signature role.');
        }
        $signerName = trim($signerName);
        if ($signerName === '') {
            throw new \InvalidArgumentException('Signer name is required.');
        }

        $pngBinary = self::decodeDataUrl($dataUrl);
        if ($pngBinary === null) {
            throw new \InvalidArgumentException('No signature was captured.');
        }

        if (DiveService::find($diveId, $accountId) === null) {
            throw new \InvalidArgumentException('Dive not found.');
        }

        // Re-signing replaces the previous image outright rather than accumulating orphaned files.
        $existing = self::findByRole($diveId, $accountId, $role);
        if ($existing !== null && $existing['media_id'] !== null) {
            MediaService::delete((int) $existing['media_id'], $accountId, $userId);
        }

        $media = MediaService::storeGeneratedPng(
            $accountId,
            $userId,
            $pngBinary,
            "dive-{$diveId}-{$role}-signature.png",
            'dive_signature',
            $diveId
        );

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO dive_signatures (dive_id, account_id, role, signer_name, media_id, signed_at)
             VALUES (?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE signer_name = VALUES(signer_name), media_id = VALUES(media_id), signed_at = NOW()'
        );
        $stmt->execute([$diveId, $accountId, $role, $signerName, $media['id']]);

        AuditLogger::log('dive.signed', $accountId, $userId, 'dive', $diveId, ['role' => $role, 'signer_name' => $signerName]);

        return self::findByRole($diveId, $accountId, $role);
    }

    public static function delete(int $diveId, int $accountId, int $userId, string $role): bool
    {
        $existing = self::findByRole($diveId, $accountId, $role);
        if ($existing === null) {
            return false;
        }

        if ($existing['media_id'] !== null) {
            MediaService::delete((int) $existing['media_id'], $accountId, $userId);
        }

        Connection::pdo()->prepare('DELETE FROM dive_signatures WHERE dive_id = ? AND account_id = ? AND role = ?')
            ->execute([$diveId, $accountId, $role]);

        AuditLogger::log('dive.signature_removed', $accountId, $userId, 'dive', $diveId, ['role' => $role]);

        return true;
    }

    private static function findByRole(int $diveId, int $accountId, string $role): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM dive_signatures WHERE dive_id = ? AND account_id = ? AND role = ?');
        $stmt->execute([$diveId, $accountId, $role]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    private static function decodeDataUrl(string $dataUrl): ?string
    {
        if (!preg_match('/^data:image\/png;base64,(.+)$/', $dataUrl, $matches)) {
            return null;
        }

        $decoded = base64_decode($matches[1], true);

        return $decoded !== false && $decoded !== '' ? $decoded : null;
    }
}
