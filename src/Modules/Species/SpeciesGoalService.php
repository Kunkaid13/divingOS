<?php

declare(strict_types=1);

namespace DivingOS\Modules\Species;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;

/**
 * Species goals (brief: "See 100 species"), scoped to this module since
 * it's an explicit requirement of the Species catalogue redesign rather
 * than something to wait on Stage 9's broader cross-module Goals system for.
 * Progress/achieved are computed at display time, never stored, so they
 * can't drift from what's actually in species_encounters.
 */
final class SpeciesGoalService
{
    public const STATUSES = ['active', 'abandoned'];

    public static function listForAccount(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM species_goals WHERE account_id = ? ORDER BY status ASC, created_at DESC');
        $stmt->execute([$accountId]);

        return array_map(static fn (array $goal) => self::withProgress($goal, $accountId), $stmt->fetchAll());
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM species_goals WHERE id = ? AND account_id = ?');
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row !== false ? self::withProgress($row, $accountId) : null;
    }

    public static function create(int $accountId, array $input): array
    {
        $data = self::parseInput($input);
        self::validate($data);

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO species_goals (account_id, title, target_count, category_filter, target_date, created_at) VALUES (?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$accountId, $data['title'], $data['target_count'], $data['category_filter'], $data['target_date']]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('species.goal_created', $accountId, null, 'species_goal', $id);

        return self::find($id, $accountId);
    }

    public static function abandon(int $id, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare("UPDATE species_goals SET status = 'abandoned', updated_at = NOW() WHERE id = ? AND account_id = ?");
        $stmt->execute([$id, $accountId]);

        return $stmt->rowCount() > 0;
    }

    public static function delete(int $id, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM species_goals WHERE id = ? AND account_id = ?');
        $stmt->execute([$id, $accountId]);

        return $stmt->rowCount() > 0;
    }

    /** Species with 1+ encounters (i.e. Seen/Frequently Seen), optionally scoped to one category. */
    private static function seenCount(int $accountId, ?string $categoryFilter): int
    {
        $sql = "SELECT COUNT(*) FROM species s
                WHERE (s.account_id IS NULL OR s.account_id = ?)
                AND EXISTS (SELECT 1 FROM species_encounters se WHERE se.species_id = s.id AND se.account_id = ?)";
        $params = [$accountId, $accountId];

        if ($categoryFilter !== null) {
            $sql .= ' AND s.category = ?';
            $params[] = $categoryFilter;
        }

        $stmt = Connection::pdo()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    private static function withProgress(array $goal, int $accountId): array
    {
        $current = self::seenCount($accountId, $goal['category_filter']);
        $goal['current_count'] = $current;
        $goal['percent'] = $goal['target_count'] > 0 ? round(min($current / $goal['target_count'], 1) * 100, 1) : 0.0;
        $goal['achieved'] = $current >= $goal['target_count'];

        return $goal;
    }

    private static function parseInput(array $input): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        $int = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (int) $v;

        return [
            'title' => $str($input['title'] ?? null),
            'target_count' => $int($input['target_count'] ?? null),
            'category_filter' => in_array($input['category_filter'] ?? null, SpeciesService::CATEGORIES, true) ? $input['category_filter'] : null,
            'target_date' => $str($input['target_date'] ?? null),
        ];
    }

    private static function validate(array $data): void
    {
        if (empty($data['title'])) {
            throw new \InvalidArgumentException('Goal title is required.');
        }
        if ($data['target_count'] === null || $data['target_count'] <= 0) {
            throw new \InvalidArgumentException('Target count must be greater than zero.');
        }
    }
}
