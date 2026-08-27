<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Trips\TripService;
use PHPUnit\Framework\TestCase;

final class TripServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $tripIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'triptest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Trip Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->tripIds as $id) {
            $pdo->prepare('DELETE FROM trips WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function test_create_requires_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TripService::create($this->accountId, $this->userId, ['name' => '']);
    }

    public function test_end_date_before_start_date_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TripService::create($this->accountId, $this->userId, [
            'name' => 'Bad Dates', 'start_date' => '2026-09-10', 'end_date' => '2026-09-01',
        ]);
    }

    public function test_create_defaults_to_planning_status(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Test Trip']);
        $this->tripIds[] = (int) $trip['id'];

        $this->assertSame('Planning', $trip['status']);
    }

    public function test_account_isolation(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Private Trip']);
        $this->tripIds[] = (int) $trip['id'];

        $this->assertNull(TripService::find((int) $trip['id'], 999999));
    }

    public function test_summary_with_no_data_is_all_zero(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Empty Trip']);
        $this->tripIds[] = (int) $trip['id'];

        $summary = TripService::summary((int) $trip['id'], $this->accountId);

        $this->assertSame(0, $summary['dive_count']);
        $this->assertSame(0, $summary['bottom_time_minutes']);
        $this->assertSame(0.0, $summary['total_cost']);
        $this->assertSame(0, $summary['species_encountered']);
    }

    public function test_cost_summary_sums_line_items_not_a_typed_total(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Costed Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        TripService::addCost($tripId, $this->accountId, ['category' => 'Accommodation', 'amount' => '150.50']);
        TripService::addCost($tripId, $this->accountId, ['category' => 'Transport', 'amount' => '49.50']);

        $summary = TripService::summary($tripId, $this->accountId);
        $this->assertSame(200.0, $summary['total_cost']);
    }

    public function test_cost_requires_positive_amount(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Trip']);
        $this->tripIds[] = (int) $trip['id'];

        $this->expectException(\InvalidArgumentException::class);
        TripService::addCost((int) $trip['id'], $this->accountId, ['category' => 'Other', 'amount' => '0']);
    }

    public function test_packing_item_toggle(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $item = TripService::addPackingItem($tripId, 'Fins');
        $this->assertFalse((bool) $item['is_packed']);

        TripService::togglePackingItem((int) $item['id'], $tripId);
        $items = TripService::listPackingItems($tripId);
        $this->assertTrue((bool) $items[0]['is_packed']);
    }

    public function test_new_trip_is_seeded_with_the_default_planning_checklist(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $grouped = TripService::listPlanningItems($tripId);

        $this->assertSame(TripService::PLANNING_SECTIONS, array_keys($grouped));
        foreach (TripService::PLANNING_SECTIONS as $section) {
            $this->assertNotEmpty($grouped[$section], "Section \"{$section}\" should have seeded items.");
        }

        $totalSeeded = array_sum(array_map('count', TripService::DEFAULT_PLANNING_ITEMS));
        $progress = TripService::planningProgress($tripId);
        $this->assertSame($totalSeeded, $progress['total']);
        $this->assertSame(0, $progress['done']);
        $this->assertSame(0.0, $progress['percent']);
    }

    public function test_planning_item_toggle_updates_progress(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $grouped = TripService::listPlanningItems($tripId);
        $firstItem = $grouped[TripService::PLANNING_SECTIONS[0]][0];

        TripService::togglePlanningItem((int) $firstItem['id'], $tripId);

        $progress = TripService::planningProgress($tripId);
        $this->assertSame(1, $progress['done']);
        $this->assertGreaterThan(0.0, $progress['percent']);
    }

    public function test_custom_planning_item_can_be_added_and_removed(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $item = TripService::addPlanningItem($tripId, 'Research', 'Book a specific liveaboard');
        $this->assertSame('Research', $item['section']);
        $this->assertFalse((bool) $item['is_done']);

        $this->assertTrue(TripService::deletePlanningItem((int) $item['id'], $tripId));
    }

    public function test_planning_item_with_unknown_section_falls_back_to_first_section(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $item = TripService::addPlanningItem($tripId, 'Not A Real Section', 'Something');
        $this->assertSame(TripService::PLANNING_SECTIONS[0], $item['section']);
    }

    public function test_expanded_template_fields_round_trip_through_create_and_update(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, [
            'name' => 'Full Template Trip',
            'country' => 'Indonesia',
            'region' => 'Raja Ampat',
            'flight_cost' => '1899.50',
            'min_logged_dives_required' => '20',
            'dan_membership_active' => '1',
            'insurance_dive_coverage' => '1',
            'passport_valid' => '1',
            'visa_required' => '0',
            'passport_expiry' => '2030-01-01',
            'current_savings' => '500',
        ]);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $this->assertSame('Indonesia', $trip['country']);
        $this->assertSame('1899.50', $trip['flight_cost']);
        $this->assertSame(20, (int) $trip['min_logged_dives_required']);
        $this->assertTrue((bool) $trip['dan_membership_active']);
        $this->assertTrue((bool) $trip['insurance_dive_coverage']);
        $this->assertTrue((bool) $trip['passport_valid']);
        $this->assertFalse((bool) $trip['visa_required']);
        $this->assertSame('2030-01-01', $trip['passport_expiry']);

        // Update without dan_membership_active present (unchecked checkbox) should clear it to false.
        $updated = TripService::update($tripId, $this->accountId, $this->userId, [
            'name' => 'Full Template Trip', 'country' => 'Indonesia', 'passport_valid' => '1',
        ]);
        $this->assertFalse((bool) $updated['dan_membership_active']);
        $this->assertTrue((bool) $updated['passport_valid']);
    }

    public function test_update_savings_persists_and_rejects_negative(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $updated = TripService::updateSavings($tripId, $this->accountId, '450.50');
        $this->assertSame(450.5, (float) $updated['current_savings']);

        $cleared = TripService::updateSavings($tripId, $this->accountId, '');
        $this->assertNull($cleared['current_savings']);

        $this->expectException(\InvalidArgumentException::class);
        TripService::updateSavings($tripId, $this->accountId, '-10');
    }

    public function test_summary_counts_distinct_species_seen_on_the_trips_dives(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Species Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $pdo->prepare("INSERT INTO species (account_id, common_name, created_at) VALUES (?, 'Test Clownfish', NOW())")
            ->execute([$this->accountId]);
        $speciesId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, created_at) VALUES (?, ?, '2026-01-01', 'Reef', ?, NOW())")
            ->execute([$this->accountId, $this->userId, $tripId]);
        $diveId = (int) $pdo->lastInsertId();

        $pdo->prepare('INSERT INTO species_encounters (species_id, account_id, dive_id, encounter_date, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$speciesId, $this->accountId, $diveId, '2026-01-01']);

        $summary = TripService::summary($tripId, $this->accountId);
        $this->assertSame(1, $summary['species_encountered']);

        $pdo->prepare('DELETE FROM species_encounters WHERE dive_id = ?')->execute([$diveId]);
        $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$diveId]);
        $pdo->prepare('DELETE FROM species WHERE id = ?')->execute([$speciesId]);
    }

    public function test_dive_history_matches_destination_against_site_name_country_or_region(): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare("INSERT INTO dive_sites (account_id, name, country, region, created_at) VALUES (?, 'Test Reef', 'Testland', 'North Coast', NOW())")
            ->execute([$this->accountId]);
        $siteId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, dive_site_id, created_at) VALUES (?, ?, '2026-01-01', 'Test Reef', ?, NOW())")
            ->execute([$this->accountId, $this->userId, $siteId]);
        $diveId = (int) $pdo->lastInsertId();

        $matches = TripService::diveHistoryForDestination($this->accountId, 'Testland');
        $this->assertCount(1, $matches);
        $this->assertSame($diveId, (int) $matches[0]['id']);

        $this->assertSame([], TripService::diveHistoryForDestination($this->accountId, ''));
        $this->assertSame([], TripService::diveHistoryForDestination($this->accountId, 'Nowhere Relevant'));

        $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$diveId]);
        $pdo->prepare('DELETE FROM dive_sites WHERE id = ?')->execute([$siteId]);
    }
}
