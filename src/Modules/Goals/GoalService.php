<?php

declare(strict_types=1);

namespace DivingOS\Modules\Goals;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Certifications\CertificationService;
use DivingOS\Modules\DiveLog\DiveService;

/**
 * Goals (brief §16) — the quantifiable half of "Goals & Bucket List".
 * Scoped to targets with real progress derivable from data already in the
 * app (dive count, a specific dive type's count, trip count, a specific
 * certification) plus a manually-tracked 'custom' type for anything else
 * (e.g. a skill or photography goal with no single data source). Progress
 * and completion date are computed at display time for every type except
 * 'custom' — never stored, so they can't drift from the underlying dives/
 * trips/certifications (same principle as species goals).
 *
 * Aspirational one-off wishes (a specific site, a country, a not-yet-earned
 * certification) live in the separate Bucket List module instead — see
 * BucketListService — since those are usually marked done manually rather
 * than computed from a target count.
 */
final class GoalService
{
    public const TYPES = ['dive_count', 'dive_type_count', 'trip_count', 'certification', 'custom'];
    public const STATUSES = ['active', 'abandoned'];

    public static function listForAccount(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM goals WHERE account_id = ? ORDER BY status ASC, created_at DESC');
        $stmt->execute([$accountId]);

        return array_map(static fn (array $goal) => self::withProgress($goal, $accountId), $stmt->fetchAll());
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM goals WHERE id = ? AND account_id = ?');
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row !== false ? self::withProgress($row, $accountId) : null;
    }

    public static function create(int $accountId, int $userId, array $input): array
    {
        $data = self::parseInput($input, $accountId);
        self::validate($data);

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO goals (account_id, title, goal_type, target_count, dive_type_filter, related_certification_id, target_date, notes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $accountId, $data['title'], $data['goal_type'], $data['target_count'],
            $data['dive_type_filter'], $data['related_certification_id'], $data['target_date'], $data['notes'],
        ]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('goal.created', $accountId, $userId, 'goal', $id);

        return self::find($id, $accountId);
    }

    public static function abandon(int $id, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare("UPDATE goals SET status = 'abandoned', updated_at = NOW() WHERE id = ? AND account_id = ?");
        $stmt->execute([$id, $accountId]);

        return $stmt->rowCount() > 0;
    }

    public static function reactivate(int $id, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare("UPDATE goals SET status = 'active', updated_at = NOW() WHERE id = ? AND account_id = ?");
        $stmt->execute([$id, $accountId]);

        return $stmt->rowCount() > 0;
    }

    /** Only meaningful for goal_type='custom' — every other type derives "achieved" live and ignores this. */
    public static function markCustomAchieved(int $id, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare("UPDATE goals SET completed_at = NOW(), updated_at = NOW() WHERE id = ? AND account_id = ? AND goal_type = 'custom'");
        $stmt->execute([$id, $accountId]);

        return $stmt->rowCount() > 0;
    }

    public static function delete(int $id, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM goals WHERE id = ? AND account_id = ?');
        $stmt->execute([$id, $accountId]);

        return $stmt->rowCount() > 0;
    }

    private static function withProgress(array $goal, int $accountId): array
    {
        $pdo = Connection::pdo();
        $target = $goal['target_count'] !== null ? (int) $goal['target_count'] : null;
        $current = 0;
        $completionDate = null;

        switch ($goal['goal_type']) {
            case 'dive_count':
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM dives WHERE account_id = ?');
                $stmt->execute([$accountId]);
                $current = (int) $stmt->fetchColumn();
                if ($target !== null && $current >= $target) {
                    $completionDate = self::nthDiveDate($accountId, $target, null);
                }
                break;

            case 'dive_type_count':
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM dives WHERE account_id = ? AND dive_type = ?');
                $stmt->execute([$accountId, $goal['dive_type_filter']]);
                $current = (int) $stmt->fetchColumn();
                if ($target !== null && $current >= $target) {
                    $completionDate = self::nthDiveDate($accountId, $target, $goal['dive_type_filter']);
                }
                break;

            case 'trip_count':
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM trips WHERE account_id = ? AND status = 'Completed'");
                $stmt->execute([$accountId]);
                $current = (int) $stmt->fetchColumn();
                $target = $target ?? 1;
                if ($current >= $target) {
                    $offset = max(0, $target - 1);
                    $stmt = $pdo->prepare("SELECT start_date FROM trips WHERE account_id = ? AND status = 'Completed' ORDER BY start_date ASC LIMIT 1 OFFSET {$offset}");
                    $stmt->execute([$accountId]);
                    $completionDate = $stmt->fetchColumn() ?: null;
                }
                break;

            case 'certification':
                $target = 1;
                if ($goal['related_certification_id'] !== null) {
                    $cert = CertificationService::find((int) $goal['related_certification_id'], $accountId);
                    if ($cert !== null) {
                        $current = 1;
                        $completionDate = $cert['issue_date'];
                    }
                }
                break;

            case 'custom':
            default:
                $target = 1;
                $current = $goal['completed_at'] !== null ? 1 : 0;
                $completionDate = $goal['completed_at'];
                break;
        }

        $goal['current_count'] = $current;
        $goal['target_count'] = $target;
        $goal['percent'] = $target > 0 ? round(min($current / $target, 1) * 100, 1) : 0.0;
        $goal['achieved'] = $target !== null && $current >= $target;
        $goal['completion_date'] = $completionDate;

        return $goal;
    }

    private static function nthDiveDate(int $accountId, int $n, ?string $diveType): ?string
    {
        $pdo = Connection::pdo();
        $offset = max(0, $n - 1);

        if ($diveType !== null) {
            $stmt = $pdo->prepare("SELECT dive_date FROM dives WHERE account_id = ? AND dive_type = ? ORDER BY dive_date ASC LIMIT 1 OFFSET {$offset}");
            $stmt->execute([$accountId, $diveType]);
        } else {
            $stmt = $pdo->prepare("SELECT dive_date FROM dives WHERE account_id = ? ORDER BY dive_date ASC LIMIT 1 OFFSET {$offset}");
            $stmt->execute([$accountId]);
        }

        $date = $stmt->fetchColumn();

        return $date ?: null;
    }

    private static function parseInput(array $input, int $accountId): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        $int = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (int) $v;

        $goalType = in_array($input['goal_type'] ?? null, self::TYPES, true) ? $input['goal_type'] : 'custom';

        $relatedCertId = $int($input['related_certification_id'] ?? null);
        if ($relatedCertId !== null && CertificationService::find($relatedCertId, $accountId) === null) {
            $relatedCertId = null;
        }

        return [
            'title' => $str($input['title'] ?? null),
            'goal_type' => $goalType,
            'target_count' => $int($input['target_count'] ?? null),
            'dive_type_filter' => in_array($input['dive_type_filter'] ?? null, DiveService::DIVE_TYPES, true) ? $input['dive_type_filter'] : null,
            'related_certification_id' => $relatedCertId,
            'target_date' => $str($input['target_date'] ?? null),
            'notes' => $str($input['notes'] ?? null),
        ];
    }

    private static function validate(array $data): void
    {
        if (empty($data['title'])) {
            throw new \InvalidArgumentException('Goal title is required.');
        }
        if (in_array($data['goal_type'], ['dive_count', 'dive_type_count'], true) && ($data['target_count'] === null || $data['target_count'] <= 0)) {
            throw new \InvalidArgumentException('Target count must be greater than zero.');
        }
        if ($data['goal_type'] === 'dive_type_count' && $data['dive_type_filter'] === null) {
            throw new \InvalidArgumentException('A dive type is required for this goal type.');
        }
    }
}
