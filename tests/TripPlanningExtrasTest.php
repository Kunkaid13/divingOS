<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Trips\TripAccommodationService;
use DivingOS\Modules\Trips\TripBudgetService;
use DivingOS\Modules\Trips\TripDestinationService;
use DivingOS\Modules\Trips\TripGearService;
use DivingOS\Modules\Trips\TripService;
use DivingOS\Modules\Trips\TripSiteResearchService;
use PHPUnit\Framework\TestCase;

/** Covers the child services built for the expanded 16-section trip planning template. */
final class TripPlanningExtrasTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $tripIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'tripextras+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Trip Extras Tester']);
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

    private function makeTrip(): int
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Extras Trip']);
        $id = (int) $trip['id'];
        $this->tripIds[] = $id;

        return $id;
    }

    public function test_destination_options_compare_and_select(): void
    {
        $tripId = $this->makeTrip();

        $a = TripDestinationService::add($tripId, ['name' => 'Raja Ampat', 'dive_quality_rating' => '10', 'cost_rating' => '3']);
        $b = TripDestinationService::add($tripId, ['name' => 'Cozumel', 'dive_quality_rating' => '8', 'cost_rating' => '7']);

        $this->assertSame(10, (int) $a['dive_quality_rating']);
        $this->assertFalse((bool) $a['is_selected']);

        TripDestinationService::select((int) $b['id'], $tripId);
        $options = TripDestinationService::listForTrip($tripId);
        $selected = array_values(array_filter($options, static fn ($o) => (bool) $o['is_selected']));
        $this->assertCount(1, $selected);
        $this->assertSame('Cozumel', $selected[0]['name']);

        // Selecting a's should clear b's flag, not accumulate two selections.
        TripDestinationService::select((int) $a['id'], $tripId);
        $options = TripDestinationService::listForTrip($tripId);
        $selectedNames = array_values(array_map(static fn ($o) => $o['name'], array_filter($options, static fn ($o) => (bool) $o['is_selected'])));
        $this->assertSame(['Raja Ampat'], $selectedNames);

        $this->assertTrue(TripDestinationService::delete((int) $b['id'], $tripId));
    }

    public function test_destination_rating_is_clamped_to_1_10(): void
    {
        $tripId = $this->makeTrip();
        $opt = TripDestinationService::add($tripId, ['name' => 'Somewhere', 'safety_rating' => '99', 'cost_rating' => '-4']);

        $this->assertSame(10, (int) $opt['safety_rating']);
        $this->assertSame(1, (int) $opt['cost_rating']);
    }

    public function test_candidate_site_stores_research_and_history_fields(): void
    {
        $tripId = $this->makeTrip();
        $site = TripSiteResearchService::add($tripId, [
            'name' => 'SS Yongala', 'dive_type' => 'Wreck', 'max_depth_m' => '28',
            'vessel_name' => 'SS Yongala', 'year_sunk' => '1911', 'marine_protected_area' => '1',
        ]);

        $this->assertNotNull($site);
        $this->assertSame('Wreck', $site['dive_type']);
        $this->assertSame(1911, (int) $site['year_sunk']);
        $this->assertTrue((bool) $site['marine_protected_area']);

        TripSiteResearchService::select((int) $site['id'], $tripId);
        $listed = TripSiteResearchService::listForTrip($tripId);
        $this->assertTrue((bool) $listed[0]['is_selected']);

        $this->assertTrue(TripSiteResearchService::delete((int) $site['id'], $tripId));
    }

    public function test_accommodation_options_compare_and_select(): void
    {
        $tripId = $this->makeTrip();
        $resort = TripAccommodationService::add($tripId, ['name' => 'Reef Resort', 'type' => 'Resort', 'price' => '1200', 'dive_package_included' => '1']);
        TripAccommodationService::add($tripId, ['name' => 'Local Guesthouse', 'type' => 'Hotel', 'price' => '400']);

        $this->assertSame('Resort', $resort['type']);
        $this->assertTrue((bool) $resort['dive_package_included']);

        TripAccommodationService::select((int) $resort['id'], $tripId);
        $options = TripAccommodationService::listForTrip($tripId);
        $this->assertSame('Reef Resort', $options[0]['name']); // selected sorts first
        $this->assertTrue((bool) $options[0]['is_selected']);
    }

    public function test_accommodation_unknown_type_falls_back_to_first(): void
    {
        $tripId = $this->makeTrip();
        $opt = TripAccommodationService::add($tripId, ['name' => 'Mystery Stay', 'type' => 'Yacht']);
        $this->assertSame(TripAccommodationService::TYPES[0], $opt['type']);
    }

    public function test_gear_item_status_and_equipment_link(): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare("INSERT INTO equipment (account_id, equipment_type, manufacturer, model, status, created_at) VALUES (?, 'BCD', 'Scubapro', 'Hydros Pro', 'Active', NOW())")
            ->execute([$this->accountId]);
        $equipmentId = (int) $pdo->lastInsertId();

        $tripId = $this->makeTrip();
        $item = TripGearService::add($tripId, $this->accountId, ['item_name' => 'BCD', 'status' => 'owned', 'linked_equipment_id' => (string) $equipmentId]);

        $this->assertSame('owned', $item['status']);
        $this->assertSame($equipmentId, (int) $item['linked_equipment_id']);

        TripGearService::setStatus((int) $item['id'], $tripId, 'rent');
        $listed = TripGearService::listForTrip($tripId);
        $this->assertSame('rent', $listed[0]['status']);

        $this->assertTrue(TripGearService::delete((int) $item['id'], $tripId));

        $pdo->prepare('DELETE FROM equipment WHERE id = ?')->execute([$equipmentId]);
    }

    public function test_gear_item_cannot_link_another_accounts_equipment(): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare("INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, 'Other', NOW())")
            ->execute(['otheruser+' . bin2hex(random_bytes(6)) . '@example.test', password_hash('x', PASSWORD_DEFAULT)]);
        $otherUserId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Other Account', 'individual', ?, 'active', NOW())")
            ->execute([$otherUserId]);
        $otherAccountId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO equipment (account_id, equipment_type, status, created_at) VALUES (?, 'Fins', 'Active', NOW())")
            ->execute([$otherAccountId]);
        $otherEquipmentId = (int) $pdo->lastInsertId();

        $tripId = $this->makeTrip();
        $item = TripGearService::add($tripId, $this->accountId, ['item_name' => 'Fins', 'status' => 'owned', 'linked_equipment_id' => (string) $otherEquipmentId]);

        $this->assertNull($item['linked_equipment_id']);

        $pdo->prepare('DELETE FROM equipment WHERE id = ?')->execute([$otherEquipmentId]);
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$otherAccountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$otherUserId]);
    }

    public function test_budget_summary_computes_planned_actual_and_difference(): void
    {
        $tripId = $this->makeTrip();
        TripBudgetService::setCategory($tripId, $this->accountId, 'Flights', '1000');
        TripBudgetService::setCategory($tripId, $this->accountId, 'Accommodation', '500');
        TripService::addCost($tripId, $this->accountId, ['category' => 'Flights', 'amount' => '1150']);
        TripService::addCost($tripId, $this->accountId, ['category' => 'Accommodation', 'amount' => '400']);

        $summary = TripBudgetService::summary($tripId, $this->accountId);
        $rowsByCategory = [];
        foreach ($summary['rows'] as $row) {
            $rowsByCategory[$row['category']] = $row;
        }

        $this->assertSame(1000.0, $rowsByCategory['Flights']['planned']);
        $this->assertSame(1150.0, $rowsByCategory['Flights']['actual']);
        $this->assertSame(150.0, $rowsByCategory['Flights']['difference']);
        $this->assertSame(-100.0, $rowsByCategory['Accommodation']['difference']);
        $this->assertSame(1500.0, $summary['total_planned']);
        $this->assertSame(1550.0, $summary['total_actual']);
    }

    public function test_setting_the_same_category_twice_updates_rather_than_duplicates(): void
    {
        $tripId = $this->makeTrip();
        TripBudgetService::setCategory($tripId, $this->accountId, 'Food', '200');
        TripBudgetService::setCategory($tripId, $this->accountId, 'Food', '350');

        $categories = TripBudgetService::listCategories($tripId);
        $this->assertCount(1, $categories);
        $this->assertSame(350.0, (float) $categories[0]['planned_amount']);
    }

    public function test_savings_plan_computes_remaining_and_milestones(): void
    {
        $tripId = $this->makeTrip();
        TripBudgetService::setCategory($tripId, $this->accountId, 'Flights', '1000');
        TripBudgetService::setCategory($tripId, $this->accountId, 'Accommodation', '1000');
        TripService::updateSavings($tripId, $this->accountId, '500');

        $trip = TripService::find($tripId, $this->accountId);
        $plan = TripBudgetService::savingsPlan($trip, $this->accountId);

        $this->assertSame(2000.0, $plan['total_cost']);
        $this->assertSame(500.0, $plan['current_savings']);
        $this->assertSame(1500.0, $plan['remaining']);
        $this->assertSame(25.0, $plan['percent_funded']);

        $reached = array_column(array_filter($plan['milestones'], static fn ($m) => $m['reached']), 'percent');
        $this->assertSame([25], $reached);
    }

    public function test_savings_plan_with_no_budget_falls_back_to_actual_spend(): void
    {
        $tripId = $this->makeTrip();
        TripService::addCost($tripId, $this->accountId, ['category' => 'Other', 'amount' => '800']);

        $trip = TripService::find($tripId, $this->accountId);
        $plan = TripBudgetService::savingsPlan($trip, $this->accountId);

        $this->assertSame(800.0, $plan['total_cost']);
    }
}
