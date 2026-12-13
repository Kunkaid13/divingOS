<?php

declare(strict_types=1);

namespace DivingOS\Modules\Species;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Search\SearchService;

/**
 * Species catalogue (redesigned from Stage 7's simpler tracker).
 *
 * Official catalogue vs. private entries is encoded purely by
 * `account_id IS NULL` — never a separate flag, so there's nothing that
 * can drift out of sync (the class of bug Stage 5 had). "Visible to an
 * account" = `account_id IS NULL OR account_id = ?`; "editable by an
 * account" = `account_id = ?` exactly (global/official entries are
 * read-only to regular users — admin promotion is the only way in/out of
 * account_id IS NULL, see promote()/reject()).
 */
final class SpeciesService
{
    public const CATEGORIES = ['Fish', 'Shark', 'Ray', 'Turtle', 'Mammal', 'Cephalopod', 'Crustacean', 'Mollusc', 'Coral', 'Flora', 'Other'];
    public const DIFFICULTIES = ['Easy', 'Moderate', 'Difficult', 'Very Difficult'];
    public const CONSERVATION_STATUSES = ['Least Concern', 'Near Threatened', 'Vulnerable', 'Endangered', 'Critically Endangered', 'Extinct in the Wild', 'Extinct', 'Data Deficient', 'Not Evaluated'];

    /**
     * Catalogue browse with optional filters. Each row carries this
     * account's own encounter_count/first_sighting/is_wanted — never
     * another account's, even for a globally-visible species.
     *
     * @param array{category?: string, difficulty?: string, habitat?: string, search?: string, parent_species_id?: int, group_only?: bool} $filters
     */
    public static function browseForAccount(int $accountId, array $filters = []): array
    {
        $where = ['(s.account_id IS NULL OR s.account_id = ?)'];
        $params = [$accountId];

        if (!empty($filters['category'])) {
            $where[] = 's.category = ?';
            $params[] = $filters['category'];
        }
        if (!empty($filters['difficulty'])) {
            $where[] = 's.difficulty = ?';
            $params[] = $filters['difficulty'];
        }
        if (!empty($filters['habitat'])) {
            $where[] = 's.habitat LIKE ?';
            $params[] = '%' . $filters['habitat'] . '%';
        }
        if (!empty($filters['search'])) {
            $where[] = '(s.common_name LIKE ? OR s.scientific_name LIKE ? OR EXISTS (SELECT 1 FROM species_aliases sa WHERE sa.species_id = s.id AND sa.common_name LIKE ?))';
            $needle = '%' . $filters['search'] . '%';
            $params[] = $needle;
            $params[] = $needle;
            $params[] = $needle;
        }
        if (array_key_exists('parent_species_id', $filters)) {
            if ($filters['parent_species_id'] === null) {
                $where[] = 's.parent_species_id IS NULL';
            } else {
                $where[] = 's.parent_species_id = ?';
                $params[] = $filters['parent_species_id'];
            }
        }
        if (!empty($filters['group_only'])) {
            $where[] = 's.is_group = 1';
        }

        $sql = 'SELECT s.*, ' . self::statsSelect() . '
                FROM species s
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY s.is_group DESC, s.common_name ASC';

        // statsSelect() has two account-scoped subqueries, both need the account id.
        $stmt = Connection::pdo()->prepare($sql);
        $stmt->execute([$accountId, $accountId, ...$params]);

        return $stmt->fetchAll();
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT s.*, ' . self::statsSelect() . '
             FROM species s
             WHERE s.id = ? AND (s.account_id IS NULL OR s.account_id = ?)'
        );
        $stmt->execute([$accountId, $accountId, $id, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Same account-scoped stats fragment used by browseForAccount() and find() — kept in one place so they can't disagree. */
    private static function statsSelect(): string
    {
        return "
            (SELECT COUNT(*) FROM species_encounters se WHERE se.species_id = s.id AND se.account_id = ?) AS encounter_count,
            (SELECT MIN(se.encounter_date) FROM species_encounters se WHERE se.species_id = s.id AND se.account_id = ?) AS first_sighting
        ";
    }

    public static function isVisible(?array $species, int $accountId): bool
    {
        return $species !== null && ($species['account_id'] === null || (int) $species['account_id'] === $accountId);
    }

    public static function isEditable(?array $species, int $accountId): bool
    {
        return $species !== null && $species['account_id'] !== null && (int) $species['account_id'] === $accountId;
    }

    public static function childrenOf(int $parentId, int $accountId): array
    {
        return self::browseForAccount($accountId, ['parent_species_id' => $parentId]);
    }

    public static function groupOptions(int $accountId): array
    {
        return self::browseForAccount($accountId, ['group_only' => true]);
    }

    public static function create(int $accountId, int $userId, array $input): array
    {
        $data = self::parseInput($input, $accountId);
        self::validate($data);

        $pdo = Connection::pdo();
        $columns = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $columnList = implode(', ', array_map(static fn (string $c) => "`{$c}`", $columns));

        $stmt = $pdo->prepare(
            "INSERT INTO species ({$columnList}, account_id, created_by_user_id, review_status, created_at)
             VALUES ({$placeholders}, ?, ?, 'pending', NOW())"
        );
        $stmt->execute([...array_values($data), $accountId, $userId]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('species.created', $accountId, $userId, 'species', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function update(int $id, int $accountId, int $userId, array $input): ?array
    {
        $existing = self::find($id, $accountId);
        if (!self::isEditable($existing, $accountId)) {
            return null;
        }

        $data = self::parseInput($input, $accountId);
        self::validate($data);

        $pdo = Connection::pdo();
        $assignments = implode(', ', array_map(static fn (string $c) => "`{$c}` = ?", array_keys($data)));
        $stmt = $pdo->prepare("UPDATE species SET {$assignments}, updated_at = NOW() WHERE id = ? AND account_id = ?");
        $stmt->execute([...array_values($data), $id, $accountId]);

        AuditLogger::log('species.updated', $accountId, $userId, 'species', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function delete(int $id, int $accountId, int $userId): bool
    {
        $existing = self::find($id, $accountId);
        if (!self::isEditable($existing, $accountId)) {
            return false;
        }

        Connection::pdo()->prepare('DELETE FROM species WHERE id = ? AND account_id = ?')->execute([$id, $accountId]);
        AuditLogger::log('species.deleted', $accountId, $userId, 'species', $id);
        SearchService::remove('species', $id);

        return true;
    }

    // --- Aliases / scientific-name revisions ---------------------------

    public static function listAliases(int $speciesId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM species_aliases WHERE species_id = ? ORDER BY common_name ASC');
        $stmt->execute([$speciesId]);

        return $stmt->fetchAll();
    }

    public static function addAlias(int $speciesId, int $accountId, string $commonName): bool
    {
        if (!self::isEditable(self::find($speciesId, $accountId), $accountId) || trim($commonName) === '') {
            return false;
        }

        Connection::pdo()
            ->prepare('INSERT INTO species_aliases (species_id, common_name, created_at) VALUES (?, ?, NOW())')
            ->execute([$speciesId, trim($commonName)]);

        return true;
    }

    public static function listScientificNames(int $speciesId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM species_scientific_names WHERE species_id = ? ORDER BY created_at DESC');
        $stmt->execute([$speciesId]);

        return $stmt->fetchAll();
    }

    public static function addScientificNameRevision(int $speciesId, int $accountId, string $scientificName, ?string $note = null): bool
    {
        if (!self::isEditable(self::find($speciesId, $accountId), $accountId) || trim($scientificName) === '') {
            return false;
        }

        $pdo = Connection::pdo();
        $pdo->prepare('UPDATE species_scientific_names SET is_current = 0 WHERE species_id = ?')->execute([$speciesId]);
        $pdo->prepare('INSERT INTO species_scientific_names (species_id, scientific_name, is_current, note, created_at) VALUES (?, ?, 1, ?, NOW())')
            ->execute([$speciesId, trim($scientificName), $note !== null && trim($note) !== '' ? trim($note) : null]);
        $pdo->prepare('UPDATE species SET scientific_name = ? WHERE id = ?')->execute([trim($scientificName), $speciesId]);

        return true;
    }

    // --- Admin review/promotion -----------------------------------------

    public static function adminListPendingReview(): array
    {
        $stmt = Connection::pdo()->query(
            "SELECT s.*, u.name AS creator_name, a.name AS account_name
             FROM species s
             LEFT JOIN users u ON u.id = s.created_by_user_id
             LEFT JOIN accounts a ON a.id = s.account_id
             WHERE s.account_id IS NOT NULL AND s.review_status = 'pending'
             ORDER BY s.created_at ASC"
        );

        return $stmt->fetchAll();
    }

    public static function promote(int $speciesId, int $adminUserId): ?array
    {
        $pdo = Connection::pdo();
        $stmt = $pdo->prepare('SELECT * FROM species WHERE id = ? AND account_id IS NOT NULL');
        $stmt->execute([$speciesId]);
        $species = $stmt->fetch();
        if (!$species) {
            return null;
        }

        $pdo->prepare(
            "UPDATE species SET promoted_from_account_id = account_id, account_id = NULL, review_status = 'approved', promoted_by_user_id = ?, promoted_at = NOW() WHERE id = ?"
        )->execute([$adminUserId, $speciesId]);

        AuditLogger::log('species.promoted', null, $adminUserId, 'species', $speciesId, ['from_account_id' => $species['account_id']]);

        $find = $pdo->prepare('SELECT * FROM species WHERE id = ?');
        $find->execute([$speciesId]);

        return $find->fetch();
    }

    public static function reject(int $speciesId, int $adminUserId): bool
    {
        $stmt = Connection::pdo()->prepare("UPDATE species SET review_status = 'rejected' WHERE id = ? AND account_id IS NOT NULL");
        $stmt->execute([$speciesId]);

        if ($stmt->rowCount() > 0) {
            AuditLogger::log('species.rejected', null, $adminUserId, 'species', $speciesId);
            return true;
        }

        return false;
    }

    // --- internals -------------------------------------------------------

    private static function reindex(int $id, int $accountId, array $data): void
    {
        $aliases = implode(' ', array_column(self::listAliases($id), 'common_name'));
        $title = trim($data['common_name'] . ($data['scientific_name'] ? ' (' . $data['scientific_name'] . ')' : ''));
        $body = trim(($data['description'] ?? '') . ' ' . $aliases);
        SearchService::index('species', $id, $accountId, $title, $body !== '' ? $body : null);
    }

    private static function parseInput(array $input, int $accountId): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        $float = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (float) $v;

        $parentId = null;
        if (!empty($input['parent_species_id'])) {
            $parent = self::find((int) $input['parent_species_id'], $accountId);
            $parentId = $parent !== null ? (int) $parent['id'] : null;
        }

        return [
            'parent_species_id' => $parentId,
            'is_group' => !empty($input['is_group']) ? 1 : 0,
            'common_name' => $str($input['common_name'] ?? null),
            'scientific_name' => $str($input['scientific_name'] ?? null),
            'category' => in_array($input['category'] ?? null, self::CATEGORIES, true) ? $input['category'] : null,
            'family' => $str($input['family'] ?? null),
            'description' => $str($input['description'] ?? null),
            'habitat' => $str($input['habitat'] ?? null),
            'depth_range_min_m' => $float($input['depth_range_min_m'] ?? null),
            'depth_range_max_m' => $float($input['depth_range_max_m'] ?? null),
            'geographic_distribution' => $str($input['geographic_distribution'] ?? null),
            'identification_notes' => $str($input['identification_notes'] ?? null),
            'similar_species' => $str($input['similar_species'] ?? null),
            'typical_encounter_info' => $str($input['typical_encounter_info'] ?? null),
            'conservation_status' => $str($input['conservation_status'] ?? null),
            'difficulty' => in_array($input['difficulty'] ?? null, self::DIFFICULTIES, true) ? $input['difficulty'] : null,
            'notes' => $str($input['notes'] ?? null),
        ];
    }

    private static function validate(array $data): void
    {
        if (empty($data['common_name'])) {
            throw new \InvalidArgumentException('Common name is required.');
        }
        if ($data['depth_range_min_m'] !== null && $data['depth_range_max_m'] !== null && $data['depth_range_min_m'] > $data['depth_range_max_m']) {
            throw new \InvalidArgumentException('Minimum depth cannot be greater than maximum depth.');
        }
    }
}
