<?php

declare(strict_types=1);

namespace DivingOS\Modules\Journal;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Search\SearchService;

/**
 * Journal / Blog (brief §13). Account-scoped like every other module, with
 * one deliberate exception: findByShareToken() is intentionally NOT scoped
 * by account — the whole point of a share link is that someone without an
 * account (or session) can open it. Access control there is "does the
 * token match AND is visibility shared/public", not tenant membership.
 */
final class JournalService
{
    public const VISIBILITIES = ['private', 'shared', 'public'];

    public static function listForAccount(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT j.*, d.dive_number, d.dive_date, d.dive_site_name
             FROM journal_entries j
             LEFT JOIN dives d ON d.id = j.dive_id
             WHERE j.account_id = ?
             ORDER BY j.created_at DESC'
        );
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT j.*, d.dive_number, d.dive_date, d.dive_site_name, d.max_depth_m, d.water_temp_c, d.visibility_m, d.current, d.access_type
             FROM journal_entries j
             LEFT JOIN dives d ON d.id = j.dive_id
             WHERE j.id = ? AND j.account_id = ?'
        );
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Unauthenticated lookup for /j/{token} — see class docblock. */
    public static function findByShareToken(string $token): ?array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT j.*, d.dive_number, d.dive_date, d.dive_site_name, d.max_depth_m, d.water_temp_c, d.visibility_m, d.current, d.access_type
             FROM journal_entries j
             LEFT JOIN dives d ON d.id = j.dive_id
             WHERE j.share_token = ? AND j.visibility IN ('shared', 'public')"
        );
        $stmt->execute([$token]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function entriesForDive(int $diveId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT id, title, visibility, created_at FROM journal_entries WHERE dive_id = ? AND account_id = ? ORDER BY created_at DESC'
        );
        $stmt->execute([$diveId, $accountId]);

        return $stmt->fetchAll();
    }

    public static function speciesForEntry(array $entry, int $accountId): array
    {
        if (empty($entry['dive_id'])) {
            return [];
        }

        $stmt = Connection::pdo()->prepare(
            'SELECT DISTINCT s.id, s.common_name FROM species_encounters se
             JOIN species s ON s.id = se.species_id
             WHERE se.dive_id = ? AND se.account_id = ?
             ORDER BY s.common_name ASC'
        );
        $stmt->execute([$entry['dive_id'], $accountId]);

        return $stmt->fetchAll();
    }

    public static function create(int $accountId, int $userId, array $input): array
    {
        $data = self::parseInput($input);
        self::validate($data);
        $data['share_token'] = self::generateShareToken();

        $pdo = Connection::pdo();
        $columns = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $columnList = implode(', ', array_map(static fn (string $c) => "`{$c}`", $columns));

        $stmt = $pdo->prepare("INSERT INTO journal_entries ({$columnList}, account_id, user_id, created_at) VALUES ({$placeholders}, ?, ?, NOW())");
        $stmt->execute([...array_values($data), $accountId, $userId]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('journal.created', $accountId, $userId, 'journal_entry', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function update(int $id, int $accountId, int $userId, array $input): ?array
    {
        if (self::find($id, $accountId) === null) {
            return null;
        }

        $data = self::parseInput($input);
        self::validate($data);

        $pdo = Connection::pdo();
        $assignments = implode(', ', array_map(static fn (string $c) => "`{$c}` = ?", array_keys($data)));
        $stmt = $pdo->prepare("UPDATE journal_entries SET {$assignments}, updated_at = NOW() WHERE id = ? AND account_id = ?");
        $stmt->execute([...array_values($data), $id, $accountId]);

        AuditLogger::log('journal.updated', $accountId, $userId, 'journal_entry', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function delete(int $id, int $accountId, int $userId): bool
    {
        if (self::find($id, $accountId) === null) {
            return false;
        }

        Connection::pdo()->prepare('DELETE FROM journal_entries WHERE id = ? AND account_id = ?')->execute([$id, $accountId]);
        AuditLogger::log('journal.deleted', $accountId, $userId, 'journal_entry', $id);
        SearchService::remove('journal_entry', $id);

        return true;
    }

    private static function reindex(int $id, int $accountId, array $data): void
    {
        SearchService::index('journal_entry', $id, $accountId, $data['title'], $data['body']);
    }

    private static function generateShareToken(): string
    {
        do {
            $token = bin2hex(random_bytes(16));
            $stmt = Connection::pdo()->prepare('SELECT id FROM journal_entries WHERE share_token = ?');
            $stmt->execute([$token]);
        } while ($stmt->fetchColumn() !== false);

        return $token;
    }

    private static function parseInput(array $input): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        $int = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (int) $v;

        return [
            'dive_id' => $int($input['dive_id'] ?? null),
            'title' => $str($input['title'] ?? null),
            'body' => $str($input['body'] ?? null) ?? '',
            'highlights' => $str($input['highlights'] ?? null),
            'lessons_learned' => $str($input['lessons_learned'] ?? null),
            'rating' => $int($input['rating'] ?? null),
            'visibility' => in_array($input['visibility'] ?? null, self::VISIBILITIES, true) ? $input['visibility'] : 'private',
        ];
    }

    private static function validate(array $data): void
    {
        if (empty($data['title'])) {
            throw new \InvalidArgumentException('Title is required.');
        }
        if ($data['rating'] !== null && ($data['rating'] < 1 || $data['rating'] > 5)) {
            throw new \InvalidArgumentException('Rating must be between 1 and 5.');
        }
    }
}
