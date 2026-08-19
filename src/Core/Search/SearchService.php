<?php

declare(strict_types=1);

namespace DivingOS\Core\Search;

use DivingOS\Core\Database\Connection;

/**
 * Foundation only (brief §3 "Search capability"). searchable_index stays
 * empty until later-stage modules call index() as they create/update their
 * own records (dive sites, journal entries, species, etc). search() already
 * works end-to-end against MySQL FULLTEXT — there's just nothing indexed
 * yet in Stage 1.
 */
final class SearchService
{
    public static function index(string $entityType, int $entityId, int $accountId, string $title, ?string $body = null): void
    {
        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO searchable_index (entity_type, entity_id, account_id, title, body, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body), updated_at = NOW()'
        );
        $stmt->execute([$entityType, $entityId, $accountId, $title, $body]);
    }

    public static function remove(string $entityType, int $entityId): void
    {
        Connection::pdo()
            ->prepare('DELETE FROM searchable_index WHERE entity_type = ? AND entity_id = ?')
            ->execute([$entityType, $entityId]);
    }

    public static function search(string $query, int $accountId, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $stmt = Connection::pdo()->prepare(
            'SELECT entity_type, entity_id, title,
                    MATCH(title, body) AGAINST (? IN NATURAL LANGUAGE MODE) AS relevance
             FROM searchable_index
             WHERE account_id = ? AND MATCH(title, body) AGAINST (? IN NATURAL LANGUAGE MODE)
             ORDER BY relevance DESC
             LIMIT ?'
        );
        $stmt->bindValue(1, $query);
        $stmt->bindValue(2, $accountId, \PDO::PARAM_INT);
        $stmt->bindValue(3, $query);
        $stmt->bindValue(4, $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
