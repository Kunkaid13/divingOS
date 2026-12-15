<?php

declare(strict_types=1);

namespace DivingOS\Modules\Trips;

use DivingOS\Core\Database\Connection;

/**
 * Accommodation Planning (planning-template section 5) — compare
 * Resort/Self-catering/Hotel options side by side before picking one.
 * Additive to the existing free-text `trips.accommodation` field (which
 * stays as a simple summary/fallback) rather than replacing it.
 */
final class TripAccommodationService
{
    public const TYPES = ['Resort', 'Self-catering', 'Hotel'];

    public static function listForTrip(int $tripId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM trip_accommodation_options WHERE trip_id = ? ORDER BY is_selected DESC, id ASC');
        $stmt->execute([$tripId]);

        return $stmt->fetchAll();
    }

    public static function add(int $tripId, array $input): ?array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            return null;
        }
        $type = in_array($input['type'] ?? null, self::TYPES, true) ? $input['type'] : self::TYPES[0];
        $bool = static fn ($v) => ($v === null || $v === '' || $v === '0') ? 0 : 1; // ints: strict MySQL rejects a bound false
        $price = $input['price'] ?? null;

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO trip_accommodation_options
                (trip_id, type, name, price, dive_package_included, kitchen_available, breakfast_included, distance_to_dive_sites, pros, cons, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $tripId,
            $type,
            $name,
            ($price === null || trim((string) $price) === '') ? null : (float) $price,
            $bool($input['dive_package_included'] ?? null),
            $bool($input['kitchen_available'] ?? null),
            $bool($input['breakfast_included'] ?? null),
            trim((string) ($input['distance_to_dive_sites'] ?? '')) ?: null,
            trim((string) ($input['pros'] ?? '')) ?: null,
            trim((string) ($input['cons'] ?? '')) ?: null,
        ]);
        $id = (int) $pdo->lastInsertId();

        $find = $pdo->prepare('SELECT * FROM trip_accommodation_options WHERE id = ?');
        $find->execute([$id]);

        return $find->fetch();
    }

    public static function select(int $id, int $tripId): bool
    {
        $pdo = Connection::pdo();
        $pdo->prepare('UPDATE trip_accommodation_options SET is_selected = FALSE WHERE trip_id = ?')->execute([$tripId]);
        $stmt = $pdo->prepare('UPDATE trip_accommodation_options SET is_selected = TRUE WHERE id = ? AND trip_id = ?');
        $stmt->execute([$id, $tripId]);

        return $stmt->rowCount() > 0;
    }

    public static function delete(int $id, int $tripId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM trip_accommodation_options WHERE id = ? AND trip_id = ?');
        $stmt->execute([$id, $tripId]);

        return $stmt->rowCount() > 0;
    }
}
