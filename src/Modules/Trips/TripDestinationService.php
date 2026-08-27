<?php

declare(strict_types=1);

namespace DivingOS\Modules\Trips;

use DivingOS\Core\Database\Connection;

/**
 * Destination Selection (planning-template section 2) — compare several
 * candidate destinations on the template's 8 rating categories (1-10)
 * before committing to one. A trip can have zero of these (destination
 * just typed straight onto the trip) or several, with one marked selected.
 */
final class TripDestinationService
{
    public const RATING_FIELDS = [
        'dive_quality_rating', 'marine_life_rating', 'conditions_rating', 'travel_difficulty_rating',
        'cost_rating', 'safety_rating', 'accommodation_rating', 'bucket_list_value_rating',
    ];

    public static function listForTrip(int $tripId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM trip_destination_options WHERE trip_id = ? ORDER BY is_selected DESC, id ASC');
        $stmt->execute([$tripId]);

        return $stmt->fetchAll();
    }

    public static function add(int $tripId, array $input): ?array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            return null;
        }

        $rating = static fn ($v) => $v === null || trim((string) $v) === '' ? null : max(1, min(10, (int) $v));

        $pdo = Connection::pdo();
        $columns = array_merge(['trip_id', 'name', 'best_time_to_visit', 'notes'], self::RATING_FIELDS);
        $values = [
            $tripId,
            $name,
            trim((string) ($input['best_time_to_visit'] ?? '')) ?: null,
            trim((string) ($input['notes'] ?? '')) ?: null,
        ];
        foreach (self::RATING_FIELDS as $field) {
            $values[] = $rating($input[$field] ?? null);
        }

        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $columnList = implode(', ', $columns);
        $stmt = $pdo->prepare("INSERT INTO trip_destination_options ({$columnList}, created_at) VALUES ({$placeholders}, NOW())");
        $stmt->execute($values);
        $id = (int) $pdo->lastInsertId();

        $find = $pdo->prepare('SELECT * FROM trip_destination_options WHERE id = ?');
        $find->execute([$id]);

        return $find->fetch();
    }

    /** Marks one option selected, clearing the flag on the trip's other options. */
    public static function select(int $id, int $tripId): bool
    {
        $pdo = Connection::pdo();
        $pdo->prepare('UPDATE trip_destination_options SET is_selected = FALSE WHERE trip_id = ?')->execute([$tripId]);
        $stmt = $pdo->prepare('UPDATE trip_destination_options SET is_selected = TRUE WHERE id = ? AND trip_id = ?');
        $stmt->execute([$id, $tripId]);

        return $stmt->rowCount() > 0;
    }

    public static function delete(int $id, int $tripId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM trip_destination_options WHERE id = ? AND trip_id = ?');
        $stmt->execute([$id, $tripId]);

        return $stmt->rowCount() > 0;
    }
}
