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

    /**
     * Matches the Budget & Savings section of the user's planning template —
     * each category gets a "Planned" figure (trip_budget_categories) and an
     * "Actual" figure (SUM of trip_costs in that category), see TripBudgetService.
     */
    public const COST_CATEGORIES = [
        'Flights', 'Accommodation', 'Diving', 'Equipment Rental', 'Transport', 'Food',
        'Travel Insurance', 'DAN Coverage', 'Passport/Visa', 'Emergency Fund', 'Spending Money', 'Other',
    ];

    /**
     * The trip-planning process — originally a raw brain-dump list
     * reorganized into 4 phases, later expanded to match the user's
     * full 16-section planning template: destination/goals and research
     * stay as before, and the template's Booking/Preparation/Final-Countdown
     * timeline becomes three more checklist sections here rather than new
     * schema (a timeline is just a checklist with a "when" in the text).
     * "Trip Goals" (main objectives / side quests) fold into Destination &
     * Goals rather than a separate "quest" system — this checklist already
     * *is* that system (add a custom item per objective/side quest).
     * Every new trip is seeded with these so there's always a starting
     * checklist — users can still add their own items per section or
     * delete ones that don't apply, same as the packing list.
     */
    public const PLANNING_SECTIONS = [
        'Destination & Goals', 'Research', 'Budget & Savings',
        'Booking Phase', 'Preparation Phase', 'Final Countdown', 'Travel & Safety Admin',
    ];
    public const DEFAULT_PLANNING_ITEMS = [
        'Destination & Goals' => [
            'Pick a destination',
            'Write your primary quest (the one thing that makes this trip a success)',
            'Set main objectives and optional side-quest goals',
            'Review your dive history at this destination',
        ],
        'Research' => [
            'Accommodation options (resort / self-catering / hotel)',
            'Food options',
            'Flights',
            'Vehicle / gear rental',
            'Dive sites — marine life & conditions',
            'Gear requirements',
            'Certification requirements',
        ],
        'Budget & Savings' => [
            'Set a budget per category',
            'Set up a savings plan',
            'Track spending',
        ],
        'Booking Phase' => [
            'Book flights',
            'Book accommodation',
            'Book dive package / trips',
            'Purchase travel insurance',
            'Register with DAN',
        ],
        'Preparation Phase' => [
            'Arrange training / refresher dives if needed',
            'Service gear / arrange rentals',
            'Confirm passport & visa',
            'Notify bank of travel',
            'Arrange pet / house / plant care',
        ],
        'Final Countdown' => [
            '30 days out: confirm all bookings',
            '30 days out: check and pack gear',
            '7 days out: check weather forecast',
            '7 days out: confirm airport transfers',
            'Day before: charge devices, print/save documents',
        ],
        'Travel & Safety Admin' => [
            'Passport and visa',
            'Travel insurance',
            'DAN notification / membership',
            'Emergency contacts',
        ],
    ];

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
     * Brief §9's completed-trip summary. Species encountered is now a real
     * computed count (the Species module didn't exist when this was first
     * written) — distinct species seen across the trip's linked dives.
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

        $species = $pdo->prepare(
            'SELECT COUNT(DISTINCT se.species_id) FROM species_encounters se
             JOIN dives d ON d.id = se.dive_id
             WHERE d.trip_id = ? AND d.account_id = ?'
        );
        $species->execute([$tripId, $accountId]);

        return [
            'dive_count' => (int) $diveStats['dive_count'],
            'bottom_time_minutes' => (int) $diveStats['bottom_time_minutes'],
            'sites_visited' => (int) $diveStats['sites_visited'],
            'total_cost' => (float) $cost->fetchColumn(),
            'media_count' => (int) $media->fetchColumn(),
            'species_encountered' => (int) $species->fetchColumn(),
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
        self::seedDefaultPlanningItems($id);

        return self::find($id, $accountId);
    }

    private static function seedDefaultPlanningItems(int $tripId): void
    {
        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO trip_planning_items (trip_id, section, item_text, sort_order, created_at) VALUES (?, ?, ?, ?, NOW())'
        );

        $order = 0;
        foreach (self::DEFAULT_PLANNING_ITEMS as $section => $items) {
            foreach ($items as $itemText) {
                $stmt->execute([$tripId, $section, $itemText, $order]);
                $order++;
            }
        }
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
        $dec = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (float) $v;
        $int = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (int) $v;
        $bool = static fn ($v) => ($v === null || $v === '' || $v === '0') ? 0 : 1; // ints: strict MySQL rejects a bound false

        return [
            'name' => $str($input['name'] ?? null),
            'start_date' => $str($input['start_date'] ?? null),
            'end_date' => $str($input['end_date'] ?? null),
            'destination' => $str($input['destination'] ?? null),
            'country' => $str($input['country'] ?? null),
            'region' => $str($input['region'] ?? null),
            'travel_companions' => $str($input['travel_companions'] ?? null),
            'trip_reason' => $str($input['trip_reason'] ?? null),
            'dream_dive' => $str($input['dream_dive'] ?? null),
            'primary_quest' => $str($input['primary_quest'] ?? null),
            'accommodation' => $str($input['accommodation'] ?? null),
            'transport' => $str($input['transport'] ?? null),
            'dive_operator' => $str($input['dive_operator'] ?? null),
            'bookings' => $str($input['bookings'] ?? null),
            'contacts' => $str($input['contacts'] ?? null),
            'notes' => $str($input['notes'] ?? null),
            'status' => in_array($input['status'] ?? null, self::STATUSES, true) ? $input['status'] : 'Planning',
            'alternative_destination' => $str($input['alternative_destination'] ?? null),
            'destination_selection_notes' => $str($input['destination_selection_notes'] ?? null),
            'best_time_to_visit' => $str($input['best_time_to_visit'] ?? null),
            'departure_airport' => $str($input['departure_airport'] ?? null),
            'arrival_airport' => $str($input['arrival_airport'] ?? null),
            'airline' => $str($input['airline'] ?? null),
            'flight_cost' => $dec($input['flight_cost'] ?? null),
            'luggage_allowance' => $str($input['luggage_allowance'] ?? null),
            'dive_gear_allowance' => $str($input['dive_gear_allowance'] ?? null),
            'ground_transport_notes' => $str($input['ground_transport_notes'] ?? null),
            'rental_vehicle_notes' => $str($input['rental_vehicle_notes'] ?? null),
            'local_logistics_notes' => $str($input['local_logistics_notes'] ?? null),
            'food_notes' => $str($input['food_notes'] ?? null),
            'required_certification' => $str($input['required_certification'] ?? null),
            'required_specialties' => $str($input['required_specialties'] ?? null),
            'min_logged_dives_required' => $int($input['min_logged_dives_required'] ?? null),
            'recommended_logged_dives' => $int($input['recommended_logged_dives'] ?? null),
            'recent_diving_requirement' => $str($input['recent_diving_requirement'] ?? null),
            'experience_gaps' => $str($input['experience_gaps'] ?? null),
            'dan_membership_active' => $bool($input['dan_membership_active'] ?? null),
            'dan_coverage_type' => $str($input['dan_coverage_type'] ?? null),
            'dan_coverage_expiry' => $str($input['dan_coverage_expiry'] ?? null),
            'travel_insurance_provider' => $str($input['travel_insurance_provider'] ?? null),
            'insurance_policy_number' => $str($input['insurance_policy_number'] ?? null),
            'insurance_coverage_dates' => $str($input['insurance_coverage_dates'] ?? null),
            'insurance_medical_coverage' => $bool($input['insurance_medical_coverage'] ?? null),
            'insurance_dive_coverage' => $bool($input['insurance_dive_coverage'] ?? null),
            'insurance_equipment_coverage' => $bool($input['insurance_equipment_coverage'] ?? null),
            'insurance_cancellation_coverage' => $bool($input['insurance_cancellation_coverage'] ?? null),
            'passport_valid' => $bool($input['passport_valid'] ?? null),
            'passport_expiry' => $str($input['passport_expiry'] ?? null),
            'passport_copies_stored' => $bool($input['passport_copies_stored'] ?? null),
            'visa_required' => $bool($input['visa_required'] ?? null),
            'visa_type' => $str($input['visa_type'] ?? null),
            'visa_status' => $str($input['visa_status'] ?? null),
            'visa_deadline' => $str($input['visa_deadline'] ?? null),
            'emergency_fund_amount' => $dec($input['emergency_fund_amount'] ?? null),
            'backup_payment_method' => $str($input['backup_payment_method'] ?? null),
            'current_savings' => $dec($input['current_savings'] ?? null),
            'best_dive_notes' => $str($input['best_dive_notes'] ?? null),
            'worst_challenge_notes' => $str($input['worst_challenge_notes'] ?? null),
            'lessons_learned' => $str($input['lessons_learned'] ?? null),
            'final_rating' => (isset($input['final_rating']) && trim((string) $input['final_rating']) !== '') ? max(1, min(5, (int) $input['final_rating'])) : null,
            'would_return' => $bool($input['would_return'] ?? null),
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

    /** Quick-edit for the Savings Plan card's "current savings" figure, without replaying the whole trip form. */
    public static function updateSavings(int $id, int $accountId, $amount): ?array
    {
        if (self::find($id, $accountId) === null) {
            return null;
        }
        $value = ($amount === null || trim((string) $amount) === '') ? null : (float) $amount;
        if ($value !== null && $value < 0) {
            throw new \InvalidArgumentException('Current savings cannot be negative.');
        }

        Connection::pdo()
            ->prepare('UPDATE trips SET current_savings = ?, updated_at = NOW() WHERE id = ? AND account_id = ?')
            ->execute([$value, $id, $accountId]);

        return self::find($id, $accountId);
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

    // --- Planning checklist ---------------------------------------------

    /** @return array<string, array> items grouped by section, sections in PLANNING_SECTIONS order */
    public static function listPlanningItems(int $tripId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM trip_planning_items WHERE trip_id = ? ORDER BY sort_order ASC, id ASC');
        $stmt->execute([$tripId]);

        $grouped = array_fill_keys(self::PLANNING_SECTIONS, []);
        foreach ($stmt->fetchAll() as $item) {
            $grouped[$item['section']][] = $item;
        }

        // A custom section a user typed that isn't one of the four defaults still shows, just after them.
        return $grouped;
    }

    public static function planningProgress(int $tripId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT COUNT(*) AS total, SUM(is_done) AS done FROM trip_planning_items WHERE trip_id = ?');
        $stmt->execute([$tripId]);
        $row = $stmt->fetch();

        $total = (int) $row['total'];
        $done = (int) $row['done'];

        return ['done' => $done, 'total' => $total, 'percent' => $total > 0 ? round($done / $total * 100) : 0.0];
    }

    public static function addPlanningItem(int $tripId, string $section, string $itemText): ?array
    {
        $itemText = trim($itemText);
        if ($itemText === '') {
            return null;
        }
        $section = in_array($section, self::PLANNING_SECTIONS, true) ? $section : self::PLANNING_SECTIONS[0];

        $pdo = Connection::pdo();
        $nextOrder = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM trip_planning_items WHERE trip_id = ?');
        $nextOrder->execute([$tripId]);

        $stmt = $pdo->prepare('INSERT INTO trip_planning_items (trip_id, section, item_text, sort_order, created_at) VALUES (?, ?, ?, ?, NOW())');
        $stmt->execute([$tripId, $section, $itemText, (int) $nextOrder->fetchColumn()]);
        $id = (int) $pdo->lastInsertId();

        $find = $pdo->prepare('SELECT * FROM trip_planning_items WHERE id = ?');
        $find->execute([$id]);

        return $find->fetch();
    }

    public static function togglePlanningItem(int $itemId, int $tripId): void
    {
        // completed_at records the real moment an item is checked off (used
        // by the Trip Album's Planning Timeline) — cleared again if
        // unchecked, since an unchecked item genuinely has no completion
        // date. Read-then-write (rather than a same-statement NOT/IF
        // expression) so the new/old state is unambiguous.
        $pdo = Connection::pdo();
        $current = $pdo->prepare('SELECT is_done FROM trip_planning_items WHERE id = ? AND trip_id = ?');
        $current->execute([$itemId, $tripId]);
        $row = $current->fetch();
        if ($row === false) {
            return;
        }

        $newDone = !((bool) $row['is_done']);
        $pdo->prepare('UPDATE trip_planning_items SET is_done = ?, completed_at = ? WHERE id = ? AND trip_id = ?')
            ->execute([$newDone ? 1 : 0, $newDone ? date('Y-m-d H:i:s') : null, $itemId, $tripId]);
    }

    public static function deletePlanningItem(int $itemId, int $tripId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM trip_planning_items WHERE id = ? AND trip_id = ?');
        $stmt->execute([$itemId, $tripId]);

        return $stmt->rowCount() > 0;
    }

    /**
     * "The dive site history" (brief-adjacent user request) — the account's
     * own past dives at this destination, computed live from existing dive
     * records rather than a separate stored history. Matched loosely
     * against the trip's free-text destination (no structured link exists
     * between a trip and a country/region), so this is a best-effort
     * lookup: it only finds dives whose site name, region, or country
     * contains the destination text, not a guaranteed-complete history.
     */
    public static function diveHistoryForDestination(int $accountId, ?string $destination): array
    {
        $destination = trim((string) $destination);
        if ($destination === '') {
            return [];
        }

        $stmt = Connection::pdo()->prepare(
            "SELECT d.id, d.dive_number, d.dive_date, d.dive_site_name, d.max_depth_m
             FROM dives d
             LEFT JOIN dive_sites ds ON ds.id = d.dive_site_id
             WHERE d.account_id = ?
               AND (d.dive_site_name LIKE ? OR ds.country LIKE ? OR ds.region LIKE ?)
             ORDER BY d.dive_date DESC
             LIMIT 20"
        );
        $like = '%' . $destination . '%';
        $stmt->execute([$accountId, $like, $like, $like]);

        return $stmt->fetchAll();
    }
}
