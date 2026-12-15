<?php

declare(strict_types=1);

namespace DivingOS\Modules\Trips;

use DivingOS\Core\Database\Connection;

/**
 * Dive Site Research + Dive Site History (planning-template sections 3 & 4,
 * combined onto one row — a wreck's backstory and conservation status are
 * properties of the site itself, not a separate concept). This is
 * pre-trip research on candidate sites, distinct from the account's real
 * `dive_sites` catalogue and from actual logged dives — a researched site
 * can optionally link to a real dive_sites row once one exists.
 */
final class TripSiteResearchService
{
    public const FIELDS = [
        'location_text', 'max_depth_m', 'avg_depth_m', 'dive_type',
        'signature_species', 'rare_species', 'seasonal_sightings', 'personal_target_species',
        'water_temp_c', 'visibility_m', 'current_strength', 'surface_conditions',
        'difficulty_level', 'best_season', 'min_certification', 'min_logged_dives',
        'special_training_required', 'equipment_requirements',
        'site_history', 'vessel_name', 'year_built', 'year_sunk', 'sinking_reason',
        'wreck_background', 'interesting_facts', 'conservation_status', 'marine_protected_area',
        'threats_to_site', 'conservation_projects', 'personal_interest_reason', 'linked_dive_site_id',
    ];

    private const DECIMAL_FIELDS = ['max_depth_m', 'avg_depth_m', 'water_temp_c', 'visibility_m'];
    private const INT_FIELDS = ['min_logged_dives', 'year_built', 'year_sunk', 'linked_dive_site_id'];
    private const BOOL_FIELDS = ['marine_protected_area'];

    public static function listForTrip(int $tripId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT tcs.*, ds.name AS linked_dive_site_name FROM trip_candidate_sites tcs
             LEFT JOIN dive_sites ds ON ds.id = tcs.linked_dive_site_id
             WHERE tcs.trip_id = ? ORDER BY tcs.is_selected DESC, tcs.id ASC'
        );
        $stmt->execute([$tripId]);

        return $stmt->fetchAll();
    }

    public static function add(int $tripId, array $input): ?array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            return null;
        }

        $values = ['trip_id' => $tripId, 'name' => $name];
        foreach (self::FIELDS as $field) {
            $raw = $input[$field] ?? null;
            if (in_array($field, self::BOOL_FIELDS, true)) {
                $values[$field] = ($raw === null || $raw === '' || $raw === '0') ? 0 : 1;
                continue;
            }
            if ($raw === null || trim((string) $raw) === '') {
                $values[$field] = null;
                continue;
            }
            if (in_array($field, self::DECIMAL_FIELDS, true)) {
                $values[$field] = (float) $raw;
            } elseif (in_array($field, self::INT_FIELDS, true)) {
                $values[$field] = (int) $raw;
            } else {
                $values[$field] = trim((string) $raw);
            }
        }

        $pdo = Connection::pdo();
        $columns = array_keys($values);
        $columnList = implode(', ', $columns);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $stmt = $pdo->prepare("INSERT INTO trip_candidate_sites ({$columnList}, created_at) VALUES ({$placeholders}, NOW())");
        $stmt->execute(array_values($values));
        $id = (int) $pdo->lastInsertId();

        $find = $pdo->prepare('SELECT * FROM trip_candidate_sites WHERE id = ?');
        $find->execute([$id]);

        return $find->fetch();
    }

    public static function select(int $id, int $tripId): bool
    {
        $pdo = Connection::pdo();
        $pdo->prepare('UPDATE trip_candidate_sites SET is_selected = FALSE WHERE trip_id = ?')->execute([$tripId]);
        $stmt = $pdo->prepare('UPDATE trip_candidate_sites SET is_selected = TRUE WHERE id = ? AND trip_id = ?');
        $stmt->execute([$id, $tripId]);

        return $stmt->rowCount() > 0;
    }

    public static function delete(int $id, int $tripId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM trip_candidate_sites WHERE id = ? AND trip_id = ?');
        $stmt->execute([$id, $tripId]);

        return $stmt->rowCount() > 0;
    }
}
