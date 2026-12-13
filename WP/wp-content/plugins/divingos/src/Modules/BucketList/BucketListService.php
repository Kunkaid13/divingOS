<?php

declare(strict_types=1);

namespace DivingOS\Modules\BucketList;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;

/**
 * Bucket List (brief §16, the aspirational half) — a simple wish-list of
 * one-off "I want to do this someday" diving experiences (a place, a
 * wreck, a not-yet-earned certification, a skill, an experience). Marked
 * done manually rather than computed, unlike Goals — there's usually no
 * single objective data source to derive "done" from for something like
 * "swim through a wreck" or "try cave diving". Optionally records which
 * dive fulfilled it, for a nice "completed on this dive" record.
 *
 * Species-specific bucket-list items are intentionally out of scope here —
 * the Species module already has its own Wanted status and species goals;
 * duplicating that would be two conflicting systems tracking the same
 * intent.
 */
final class BucketListService
{
    public const CATEGORIES = ['Dive Site', 'Wreck', 'Country', 'Certification', 'Skill', 'Experience', 'Trip', 'Other'];
    public const PRIORITIES = ['Someday', 'Next Trip', 'High'];
    public const STATUSES = ['not_started', 'planned', 'done'];

    public static function listForAccount(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT b.*, ds.name AS linked_dive_site_name, d.dive_date AS linked_dive_date, d.dive_number AS linked_dive_number
             FROM bucket_list_items b
             LEFT JOIN dive_sites ds ON ds.id = b.linked_dive_site_id
             LEFT JOIN dives d ON d.id = b.linked_dive_id
             WHERE b.account_id = ?
             ORDER BY (b.status = 'done') ASC, FIELD(b.priority, 'High', 'Next Trip', 'Someday'), b.created_at DESC"
        );
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT b.*, ds.name AS linked_dive_site_name, d.dive_date AS linked_dive_date, d.dive_number AS linked_dive_number
             FROM bucket_list_items b
             LEFT JOIN dive_sites ds ON ds.id = b.linked_dive_site_id
             LEFT JOIN dives d ON d.id = b.linked_dive_id
             WHERE b.id = ? AND b.account_id = ?"
        );
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function statusCounts(int $accountId): array
    {
        $counts = ['not_started' => 0, 'planned' => 0, 'done' => 0];
        foreach (self::listForAccount($accountId) as $item) {
            $counts[$item['status']]++;
        }

        return $counts;
    }

    public static function create(int $accountId, int $userId, array $input): array
    {
        $data = self::parseInput($input, $accountId);
        self::validate($data);

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO bucket_list_items (account_id, title, category, location_text, linked_dive_site_id, priority, target_date, notes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $accountId, $data['title'], $data['category'], $data['location_text'],
            $data['linked_dive_site_id'], $data['priority'], $data['target_date'], $data['notes'],
        ]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('bucket_list.created', $accountId, $userId, 'bucket_list_item', $id);

        return self::find($id, $accountId);
    }

    public static function update(int $id, int $accountId, int $userId, array $input): ?array
    {
        if (self::find($id, $accountId) === null) {
            return null;
        }

        $data = self::parseInput($input, $accountId);
        self::validate($data);

        $stmt = Connection::pdo()->prepare(
            'UPDATE bucket_list_items SET title = ?, category = ?, location_text = ?, linked_dive_site_id = ?, priority = ?, target_date = ?, notes = ?, updated_at = NOW()
             WHERE id = ? AND account_id = ?'
        );
        $stmt->execute([
            $data['title'], $data['category'], $data['location_text'],
            $data['linked_dive_site_id'], $data['priority'], $data['target_date'], $data['notes'],
            $id, $accountId,
        ]);

        AuditLogger::log('bucket_list.updated', $accountId, $userId, 'bucket_list_item', $id);

        return self::find($id, $accountId);
    }

    /** Optionally records which dive fulfilled it. */
    public static function markDone(int $id, int $accountId, int $userId, ?int $diveId = null): bool
    {
        if ($diveId !== null && !self::diveBelongsToAccount($diveId, $accountId)) {
            $diveId = null;
        }

        $stmt = Connection::pdo()->prepare(
            "UPDATE bucket_list_items SET status = 'done', achieved_at = NOW(), linked_dive_id = ?, updated_at = NOW() WHERE id = ? AND account_id = ?"
        );
        $stmt->execute([$diveId, $id, $accountId]);

        if ($stmt->rowCount() > 0) {
            AuditLogger::log('bucket_list.marked_done', $accountId, $userId, 'bucket_list_item', $id);
        }

        return $stmt->rowCount() > 0;
    }

    public static function markPlanned(int $id, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare("UPDATE bucket_list_items SET status = 'planned', updated_at = NOW() WHERE id = ? AND account_id = ?");
        $stmt->execute([$id, $accountId]);

        return $stmt->rowCount() > 0;
    }

    public static function reopen(int $id, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare(
            "UPDATE bucket_list_items SET status = 'not_started', achieved_at = NULL, linked_dive_id = NULL, updated_at = NOW() WHERE id = ? AND account_id = ?"
        );
        $stmt->execute([$id, $accountId]);

        return $stmt->rowCount() > 0;
    }

    public static function delete(int $id, int $accountId, int $userId): bool
    {
        if (self::find($id, $accountId) === null) {
            return false;
        }

        Connection::pdo()->prepare('DELETE FROM bucket_list_items WHERE id = ? AND account_id = ?')->execute([$id, $accountId]);
        AuditLogger::log('bucket_list.deleted', $accountId, $userId, 'bucket_list_item', $id);

        return true;
    }

    private static function diveBelongsToAccount(int $diveId, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare('SELECT 1 FROM dives WHERE id = ? AND account_id = ?');
        $stmt->execute([$diveId, $accountId]);

        return $stmt->fetchColumn() !== false;
    }

    private static function parseInput(array $input, int $accountId): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        $int = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (int) $v;

        $siteId = $int($input['linked_dive_site_id'] ?? null);
        if ($siteId !== null) {
            $stmt = Connection::pdo()->prepare('SELECT 1 FROM dive_sites WHERE id = ? AND account_id = ?');
            $stmt->execute([$siteId, $accountId]);
            if ($stmt->fetchColumn() === false) {
                $siteId = null;
            }
        }

        return [
            'title' => $str($input['title'] ?? null),
            'category' => in_array($input['category'] ?? null, self::CATEGORIES, true) ? $input['category'] : 'Other',
            'location_text' => $str($input['location_text'] ?? null),
            'linked_dive_site_id' => $siteId,
            'priority' => in_array($input['priority'] ?? null, self::PRIORITIES, true) ? $input['priority'] : 'Someday',
            'target_date' => $str($input['target_date'] ?? null),
            'notes' => $str($input['notes'] ?? null),
        ];
    }

    private static function validate(array $data): void
    {
        if (empty($data['title'])) {
            throw new \InvalidArgumentException('Title is required.');
        }
    }
}
