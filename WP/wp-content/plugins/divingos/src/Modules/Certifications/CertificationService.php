<?php

declare(strict_types=1);

namespace DivingOS\Modules\Certifications;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Search\SearchService;

/**
 * Certification Tracker (brief §15). Account-scoped like every other
 * module. Expiry status is computed, not stored — same "compute, don't
 * store" principle as equipment's due-status tiers.
 */
final class CertificationService
{
    public const AGENCIES = ['PADI', 'SSI', 'NAUI', 'BSAC', 'CMAS', 'RAID', 'SDI/TDI', 'GUE', 'Other'];
    private const EXPIRING_SOON_DAYS = 60;

    public static function listForAccount(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT * FROM certifications WHERE account_id = ? ORDER BY issue_date IS NULL, issue_date ASC, id ASC'
        );
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM certifications WHERE id = ? AND account_id = ?');
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return array{label: string, badge: string} */
    public static function expiryStatusFor(?string $expiryDate): array
    {
        if ($expiryDate === null) {
            return ['label' => 'No expiry', 'badge' => 'active'];
        }

        $expiry = new \DateTimeImmutable($expiryDate);
        $today = new \DateTimeImmutable('today');
        $daysUntilExpiry = (int) $today->diff($expiry)->format('%r%a');

        if ($daysUntilExpiry < 0) {
            return ['label' => 'Expired', 'badge' => 'disabled'];
        }
        if ($daysUntilExpiry <= self::EXPIRING_SOON_DAYS) {
            return ['label' => 'Expiring soon', 'badge' => 'planned'];
        }

        return ['label' => 'Valid', 'badge' => 'active'];
    }

    /**
     * Builds progression chains (brief: Open Water -> Advanced -> Rescue ->
     * Divemaster) by walking previous_certification_id. Returns a flat list
     * of chains, each ordered oldest-first; certifications with no link
     * either way are their own single-item chain.
     */
    public static function progressionChains(int $accountId): array
    {
        $certs = self::listForAccount($accountId);
        $byId = [];
        foreach ($certs as $cert) {
            $byId[(int) $cert['id']] = $cert;
        }

        $isReferencedAsPrevious = [];
        foreach ($certs as $cert) {
            if ($cert['previous_certification_id'] !== null) {
                $isReferencedAsPrevious[(int) $cert['previous_certification_id']] = true;
            }
        }

        // Chain heads = certs nothing else lists as its "previous".
        $chains = [];
        foreach ($certs as $cert) {
            if (isset($isReferencedAsPrevious[(int) $cert['id']])) {
                continue;
            }

            $chain = [];
            $current = $cert;
            while ($current !== null) {
                array_unshift($chain, $current);
                $prevId = $current['previous_certification_id'] !== null ? (int) $current['previous_certification_id'] : null;
                $current = $prevId !== null ? ($byId[$prevId] ?? null) : null;
            }
            $chains[] = $chain;
        }

        return $chains;
    }

    /** Other certifications this account holds, for the "builds on" dropdown (excludes the record being edited, if any). */
    public static function candidatesForPrevious(int $accountId, ?int $excludeId = null): array
    {
        return array_values(array_filter(
            self::listForAccount($accountId),
            static fn (array $c) => $excludeId === null || (int) $c['id'] !== $excludeId
        ));
    }

    public static function create(int $accountId, int $userId, array $input): array
    {
        $data = self::parseInput($input, $accountId);
        self::validate($data);

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO certifications (account_id, user_id, agency, name, certification_number, instructor_name, issue_date, expiry_date, previous_certification_id, prerequisites, skills, notes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $accountId, $userId,
            $data['agency'], $data['name'], $data['certification_number'], $data['instructor_name'],
            $data['issue_date'], $data['expiry_date'], $data['previous_certification_id'],
            $data['prerequisites'], $data['skills'], $data['notes'],
        ]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('certification.created', $accountId, $userId, 'certification', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function update(int $id, int $accountId, int $userId, array $input): ?array
    {
        if (self::find($id, $accountId) === null) {
            return null;
        }

        $data = self::parseInput($input, $accountId, $id);
        self::validate($data);

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'UPDATE certifications SET agency = ?, name = ?, certification_number = ?, instructor_name = ?, issue_date = ?, expiry_date = ?, previous_certification_id = ?, prerequisites = ?, skills = ?, notes = ?, updated_at = NOW()
             WHERE id = ? AND account_id = ?'
        );
        $stmt->execute([
            $data['agency'], $data['name'], $data['certification_number'], $data['instructor_name'],
            $data['issue_date'], $data['expiry_date'], $data['previous_certification_id'],
            $data['prerequisites'], $data['skills'], $data['notes'],
            $id, $accountId,
        ]);

        AuditLogger::log('certification.updated', $accountId, $userId, 'certification', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function delete(int $id, int $accountId, int $userId): bool
    {
        if (self::find($id, $accountId) === null) {
            return false;
        }

        Connection::pdo()->prepare('DELETE FROM certifications WHERE id = ? AND account_id = ?')->execute([$id, $accountId]);
        AuditLogger::log('certification.deleted', $accountId, $userId, 'certification', $id);
        SearchService::remove('certification', $id);

        return true;
    }

    private static function reindex(int $id, int $accountId, array $data): void
    {
        $title = trim(($data['agency'] ?? '') . ' ' . $data['name']);
        SearchService::index('certification', $id, $accountId, $title, $data['notes'] ?? null);
    }

    private static function parseInput(array $input, int $accountId, ?int $excludeId = null): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        $int = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (int) $v;

        $previousId = $int($input['previous_certification_id'] ?? null);
        if ($previousId !== null) {
            // Only a real, owned, distinct certification can be linked as "previous".
            $valid = self::find($previousId, $accountId) !== null && $previousId !== $excludeId;
            $previousId = $valid ? $previousId : null;
        }

        return [
            'agency' => $str($input['agency'] ?? null),
            'name' => $str($input['name'] ?? null),
            'certification_number' => $str($input['certification_number'] ?? null),
            'instructor_name' => $str($input['instructor_name'] ?? null),
            'issue_date' => $str($input['issue_date'] ?? null),
            'expiry_date' => $str($input['expiry_date'] ?? null),
            'previous_certification_id' => $previousId,
            'prerequisites' => $str($input['prerequisites'] ?? null),
            'skills' => $str($input['skills'] ?? null),
            'notes' => $str($input['notes'] ?? null),
        ];
    }

    private static function validate(array $data): void
    {
        if (empty($data['name'])) {
            throw new \InvalidArgumentException('Certification name is required.');
        }
        if ($data['issue_date'] !== null && $data['expiry_date'] !== null && $data['expiry_date'] < $data['issue_date']) {
            throw new \InvalidArgumentException('Expiry date cannot be before the issue date.');
        }
    }
}
