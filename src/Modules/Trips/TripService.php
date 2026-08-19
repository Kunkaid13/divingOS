<?php

declare(strict_types=1);

namespace DivingOS\Modules\Trips;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Search\SearchService;

/**
 * Trip Planning (brief §9). Account-scoped like every other module. Costs
 * and packing items are small related child tables — see
 * scuba_diving_platform_developer_brief.md §9 for why ("packing list" is
 * naturally a checklist, "total cost" in the completed-trip summary is far
 * more trustworthy as a SUM() over real line items than a typed-in number).
 */
final class TripService
{
    public const STATUSES = ['Planning', 'Confirmed', 'Completed', 'Cancelled'];
    public const COST_CATEGORIES = ['Accommodation', 'Transport', 'Dive Operator', 'Gear', 'Other'];

    public static function listForAccount(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM trips WHERE account_id = ? ORDER BY start_date DESC, id DESC');
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM trips WHERE id = ? AND account_id = ?');
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Brief §9's completed-trip summary. Species encountered is honestly
     * omitted (null) rather than faked as 0 — the Species module (Stage 7)
     * doesn't exist yet to have anything to count.
     */
    public static function summary(int $tripId, int $accountId): array
    {
        $pdo = Connection::pdo();

        $dives = $pdo->prepare(
            'SELECT COUNT(*) AS dive_count, COALESCE(SUM(duration_minutes), 0) AS bottom_time_minutes, COUNT(DISTINCT dive_site_id) AS sites_visited
             FROM dives WHERE trip_id = ? AND account_id = ?'
        );
        $dives->execute([$tripId, $accountId]);
        $diveStats = $dives->fetch();

        $cost = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM trip_costs WHERE trip_id = ? AND account_id = ?');
        $cost->execute([$tripId, $accountId]);

        $media = $pdo->prepare("SELECT COUNT(*) FROM media WHERE entity_type = 'trip' AND entity_id = ? AND account_id = ?");
        $media->execute([$tripId, $accountId]);

        return [
            'dive_count' => (int) $diveStats['dive_count'],
            'bottom_time_minutes' => (int) $diveStats['bottom_time_minutes'],
            'sites_visited' => (int) $diveStats['sites_visited'],
            'total_cost' => (float) $cost->fetchColumn(),
            'media_count' => (int) $media->fetchColumn(),
            'species_encountered' => null,
        ];
    }

    public static function divesForTrip(int $tripId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT id, dive_number, dive_date, dive_site_name, duration_minutes
             FROM dives WHERE trip_id = ? AND account_id = ? ORDER BY dive_date ASC'
        );
        $stmt->execute([$tripId, $accountId]);

        return $stmt->fetchAll();
    }

    /** The earliest-dated linked dive's site (with coordinates) — used for the trip's Conditions card (brief §17). Null if no dive is linked to a site with GPS coordinates. */
    public static function primaryDiveSiteForTrip(int $tripId, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT ds.* FROM dives d
             JOIN dive_sites ds ON ds.id = d.dive_site_id
             WHERE d.trip_id = ? AND d.account_id = ? AND ds.latitude IS NOT NULL AND ds.longitude IS NOT NULL
             ORDER BY d.dive_date ASC LIMIT 1'
        );
        $stmt->execute([$tripId, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function create(int $accountId, int $userId, array $input): array
    {
        $data = self::parseInput($input);
        self::validate($data);

        $pdo = Connection::pdo();
        $columns = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $columnList = implode(', ', array_map(static fn (string $c) => "`{$c}`", $columns));

        $stmt = $pdo->prepare("INSERT INTO trips ({$columnList}, account_id, created_at) VALUES ({$placeholders}, ?, NOW())");
        $stmt->execute([...array_values($data), $accountId]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('trip.created', $accountId, $userId, 'trip', $id);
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
        $stmt = $pdo->prepare("UPDATE trips SET {$assignments}, updated_at = NOW() WHERE id = ? AND account_id = ?");
        $stmt->execute([...array_values($data), $id, $accountId]);

        AuditLogger::log('trip.updated', $accountId, $userId, 'trip', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function delete(int $id, int $accountId, int $userId): bool
    {
        if (self::find($id, $accountId) === null) {
            return false;
        }

        Connection::pdo()->prepare('DELETE FROM trips WHERE id = ? AND account_id = ?')->execute([$id, $accountId]);
        AuditLogger::log('trip.deleted', $accountId, $userId, 'trip', $id);
        SearchService::remove('trip', $id);

        return true;
    }

    private static function reindex(int $id, int $accountId, array $data): void
    {
        $title = trim($data['name'] . ' — ' . ($data['destination'] ?? ''));
        $body = trim(($data['notes'] ?? '') . ' ' . ($data['destination'] ?? ''));
        SearchService::index('trip', $id, $accountId, $title, $body !== '' ? $body : null);
    }

    private static function parseInput(array $input): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);

        return [
            'name' => $str($input['name'] ?? null),
            'start_date' => $str($input['start_date'] ?? null),
            'end_date' => $str($input['end_date'] ?? null),
            'destination' => $str($input['destination'] ?? null),
            'accommodation' => $str($input['accommodation'] ?? null),
            'transport' => $str($input['transport'] ?? null),
            'dive_operator' => $str($input['dive_operator'] ?? null),
            'bookings' => $str($input['bookings'] ?? null),
            'contacts' => $str($input['contacts'] ?? null),
            'notes' => $str($input['notes'] ?? null),
            'status' => in_array($input['status'] ?? null, self::STATUSES, true) ? $input['status'] : 'Planning',
        ];
    }

    private static function validate(array $data): void
    {
        if (empty($data['name'])) {
            throw new \InvalidArgumentException('Trip name is required.');
        }
        if ($data['start_date'] !== null && $data['end_date'] !== null && $data['start_date'] > $data['end_date']) {
            throw new \InvalidArgumentException('End date must be on or after the start date.');
        }
    }

    // --- Costs -------------------------------------------------------

    public static function listCosts(int $tripId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM trip_costs WHERE trip_id = ? AND account_id = ? ORDER BY cost_date ASC, id ASC');
        $stmt->execute([$tripId, $accountId]);

        return $stmt->fetchAll();
    }

    public static function addCost(int $tripId, int $accountId, array $input): array
    {
        $category = in_array($input['category'] ?? null, self::COST_CATEGORIES, true) ? $input['category'] : 'Other';
        $description = trim((string) ($input['description'] ?? '')) ?: null;
        $amount = (float) ($input['amount'] ?? 0);
        $costDate = trim((string) ($input['cost_date'] ?? '')) ?: null;

        if ($amount <= 0) {
            throw new \InvalidArgumentException('Cost amount must be greater than zero.');
        }

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO trip_costs (trip_id, account_id, category, description, amount, cost_date, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$tripId, $accountId, $category, $description, $amount, $costDate]);
        $id = (int) $pdo->lastInsertId();

        $find = $pdo->prepare('SELECT * FROM trip_costs WHERE id = ?');
        $find->execute([$id]);

        return $find->fetch();
    }

    public static function deleteCost(int $costId, int $tripId, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM trip_costs WHERE id = ? AND trip_id = ? AND account_id = ?');
        $stmt->execute([$costId, $tripId, $accountId]);

        return $stmt->rowCount() > 0;
    }

    // --- Packing list --------------------------------------------------

    public static function listPackingItems(int $tripId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM trip_packing_items WHERE trip_id = ? ORDER BY is_packed ASC, id ASC');
        $stmt->execute([$tripId]);

        return $stmt->fetchAll();
    }

    public static function addPackingItem(int $tripId, string $itemName): ?array
    {
        $itemName = trim($itemName);
        if ($itemName === '') {
            return null;
        }

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare('INSERT INTO trip_packing_items (trip_id, item_name, created_at) VALUES (?, ?, NOW())');
        $stmt->execute([$tripId, $itemName]);
        $id = (int) $pdo->lastInsertId();

        $find = $pdo->prepare('SELECT * FROM trip_packing_items WHERE id = ?');
        $find->execute([$id]);

        return $find->fetch();
    }

    public static function togglePackingItem(int $itemId, int $tripId): void
    {
        Connection::pdo()
            ->prepare('UPDATE trip_packing_items SET is_packed = NOT is_packed WHERE id = ? AND trip_id = ?')
            ->execute([$itemId, $tripId]);
    }

    public static function deletePackingItem(int $itemId, int $tripId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM trip_packing_items WHERE id = ? AND trip_id = ?');
        $stmt->execute([$itemId, $tripId]);

        return $stmt->rowCount() > 0;
    }
}
