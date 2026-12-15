<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveSites\DiveSiteService;
use DivingOS\Modules\Trips\TripAccommodationService;
use DivingOS\Modules\Trips\TripBudgetService;
use DivingOS\Modules\Trips\TripDestinationService;
use DivingOS\Modules\Trips\TripGearService;
use DivingOS\Modules\Trips\TripImportService;
use DivingOS\Modules\Trips\TripService;
use DivingOS\Modules\Trips\TripSiteResearchService;
use PHPUnit\Framework\TestCase;

final class TripImportServiceTest extends TestCase
{
    private int $userId;
    private int $accountId;
    private string $sqlMode;

    private const PLAN = <<<'MD'
# divingOS trip planning template

Fill in what you know and leave the rest blank.

## 1. Overview

- Trip name: Ponta do Ouro December
- Status: Confirmed   (Planning / Confirmed / Completed / Cancelled)
- Start date: 18 December 2026
- End date: 2026-12-27
- Destination: Ponta do Ouro
- Country: Mozambique
- **Dream dive:** Pinnacles with the bull sharks
- Notes:
    Border opens at 07:30
    Bring cash for the park fee

## 2. Choosing the destination

Score each option 1–10 (10 = best).

### Option 1
- Name: Ponta do Ouro
- Dive quality: 9
- Marine life: 9/10
- Chosen: yes

### Option 2
- Name: Sodwana Bay
- Dive quality: 7

## 3. Dive sites

### Site 1
- Name: Anchor Reef
- Dive type: Reef
- Max depth (m): 21 m
- Marine protected area: yes
- On the plan: yes

Wreck sites only:
- Vessel name:

### Doodles Reef
- Max depth (m): 18

## 4. Accommodation

### Option 1
- Name: Back to Basics
- Type: Self-catering chalet
- Price (R): R 6 819,79
- Kitchen: yes
- Chosen: yes

## 5. Getting there and around

- Flight cost (R): 0
- Ground transport: Drive via Kosi Bay border
- Favourite colour: blue

## 7. Insurance, documents and money

- DAN membership active: yes
- Passport expiry: 2031-03-01
- Saved so far (R): R12,500.50

## 8. Budget (planned, in rand)

| Category         | Planned |
| ---------------- | ------- |
| Accommodation    | 6 819,79 |
| Diving           | 9500    |
| Food             |         |

| Date | Category | Description | Amount |
| ---- | -------- | ----------- | ------ |
| 2026-10-01 | Diving | Deposit | 2000 |

## 9. Gear

Status: Own / Rent / Buy before trip. For gear you own, use the same name as
in your divingOS Equipment list so it links up.

| Item | Status |
| ---- | ------ |
| BCD  | Own    |
| Tank | Rent   |
| Reef hook | Buy before trip |

## 10. Packing list

- Sunscreen
- Dry bag
- 

## 11. Extra checklist items

| Section | Item |
| ------- | ---- |
| Booking Phase | Book border crossing slot |
MD;

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        // Hosting MySQL usually runs in strict mode; make sure nothing relies on lenient casts.
        $this->sqlMode = (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute(['tripimport+' . bin2hex(random_bytes(6)) . '@example.test', password_hash('x', PASSWORD_DEFAULT), 'Trip Import']);
        $this->userId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach (['trip_destination_options', 'trip_accommodation_options', 'trip_candidate_sites', 'trip_gear_items', 'trip_budget_categories', 'trip_packing_items', 'trip_planning_items'] as $table) {
            $pdo->prepare("DELETE FROM {$table} WHERE trip_id IN (SELECT id FROM trips WHERE account_id = ?)")->execute([$this->accountId]);
        }
        foreach (['trip_costs', 'searchable_index', 'audit_logs'] as $table) {
            try {
                $pdo->prepare("DELETE FROM {$table} WHERE account_id = ?")->execute([$this->accountId]);
            } catch (\PDOException) {
            }
        }
        $pdo->prepare('DELETE FROM trips WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM dive_sites WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
        $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($this->sqlMode));
    }

    public function testParsesTheTemplate(): void
    {
        $d = TripImportService::parse(self::PLAN);

        $this->assertSame('Ponta do Ouro December', $d['trip']['name']);
        $this->assertSame('Confirmed', $d['trip']['status']);
        $this->assertSame('2026-12-18', $d['trip']['start_date']);
        $this->assertSame('Pinnacles with the bull sharks', $d['trip']['dream_dive']);
        $this->assertSame("Border opens at 07:30\nBring cash for the park fee\nFavourite colour: blue", $d['trip']['notes']);
        $this->assertTrue($d['trip']['dan_membership_active']);
        $this->assertSame(12500.5, $d['trip']['current_savings']);
        $this->assertSame(0.0, $d['trip']['flight_cost']);
        $this->assertSame('Drive via Kosi Bay border', $d['trip']['ground_transport_notes']);

        $this->assertCount(2, $d['destinations']);
        $this->assertSame(9, $d['destinations'][0]['marine_life_rating']);
        $this->assertTrue($d['destinations'][0]['is_selected']);

        $this->assertSame(['Anchor Reef', 'Doodles Reef'], array_column($d['sites'], 'name'));
        $this->assertSame(21.0, $d['sites'][0]['max_depth_m']);
        $this->assertTrue($d['sites'][0]['marine_protected_area']);

        $this->assertSame('Self-catering', $d['accommodation'][0]['type']);
        $this->assertSame(6819.79, $d['accommodation'][0]['price']);

        $this->assertSame(['Accommodation' => 6819.79, 'Diving' => 9500.0], $d['budget']);
        $this->assertSame([['category' => 'Diving', 'description' => 'Deposit', 'amount' => 2000.0, 'cost_date' => '2026-10-01']], $d['costs']);
        $this->assertSame(['owned', 'rent', 'purchase'], array_column($d['gear'], 'status'));
        $this->assertSame(['Sunscreen', 'Dry bag'], $d['packing']);
        $this->assertSame([['section' => 'Booking Phase', 'item_text' => 'Book border crossing slot']], $d['checklist']);
        $this->assertContains('Kept in the trip notes: Favourite colour', $d['warnings']);
    }

    public function testMoneyAndDates(): void
    {
        $this->assertSame(6819.79, TripImportService::money('R 6 819,79'));
        $this->assertSame(6819.79, TripImportService::money('R6,819.79'));
        $this->assertSame(12000.0, TripImportService::money('ZAR 12,000'));
        $this->assertSame(1.5, TripImportService::money('1.5'));
        $this->assertSame('2026-12-18', TripImportService::date('18/12/2026'));
        $this->assertSame('2026-12-18', TripImportService::date('December 18, 2026'));
        $this->assertNull(TripImportService::date('next summer'));
    }

    public function testCommitCreatesATripWithEverything(): void
    {
        $siteId = (int) DiveSiteService::create($this->accountId, $this->userId, ['name' => 'Anchor Reef'], 'metric')['id'];
        $token = TripImportService::stage($this->accountId, 'plan.md', self::PLAN);

        $result = TripImportService::commit($token, $this->accountId, $this->userId, null, ['details', 'destinations', 'sites', 'accommodation', 'budget', 'gear', 'packing', 'checklist']);

        $this->assertTrue($result['created']);
        $trip = TripService::find($result['trip_id'], $this->accountId);
        $this->assertSame('Ponta do Ouro December', $trip['name']);
        $this->assertSame('Confirmed', $trip['status']);
        $this->assertSame('2026-12-27', $trip['end_date']);
        $this->assertSame(1, (int) $trip['dan_membership_active']);

        $dest = TripDestinationService::listForTrip($result['trip_id']);
        $this->assertCount(2, $dest);
        $this->assertSame(1, (int) array_column($dest, 'is_selected', 'name')['Ponta do Ouro']);

        $sites = TripSiteResearchService::listForTrip($result['trip_id']);
        $anchor = array_values(array_filter($sites, static fn ($s) => $s['name'] === 'Anchor Reef'))[0];
        $this->assertSame($siteId, (int) $anchor['linked_dive_site_id']);
        $this->assertSame(1, (int) $anchor['is_selected']);

        $acc = TripAccommodationService::listForTrip($result['trip_id']);
        $this->assertSame('Self-catering', $acc[0]['type']);
        $this->assertSame(1, (int) $acc[0]['kitchen_available']);

        $budget = array_column(TripBudgetService::listCategories($result['trip_id']), 'planned_amount', 'category');
        $this->assertEqualsWithDelta(9500, (float) $budget['Diving'], 0.01);
        $this->assertCount(1, TripService::listCosts($result['trip_id'], $this->accountId));
        $this->assertCount(3, TripGearService::listForTrip($result['trip_id']));
        $this->assertCount(2, TripService::listPackingItems($result['trip_id']));
        $this->assertContains('Book border crossing slot', array_column(array_merge(...array_values(TripService::listPlanningItems($result['trip_id']))), 'item_text'));
    }

    public function testImportingIntoAnExistingTripOnlyFillsGapsAndSkipsDuplicates(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'My Moz trip', 'destination' => 'Ponto']);
        TripService::addPackingItem((int) $trip['id'], 'Sunscreen');

        $token = TripImportService::stage($this->accountId, 'plan.md', self::PLAN);
        $result = TripImportService::commit($token, $this->accountId, $this->userId, (int) $trip['id'], ['details', 'packing', 'budget']);
        $this->assertFalse($result['created']);
        $this->assertSame(1, $result['added']['packing']);

        $after = TripService::find((int) $trip['id'], $this->accountId);
        $this->assertSame('My Moz trip', $after['name']);
        $this->assertSame('Ponto', $after['destination']);
        $this->assertSame('Mozambique', $after['country']);

        // Running it again adds nothing new.
        $token = TripImportService::stage($this->accountId, 'plan.md', self::PLAN);
        $again = TripImportService::commit($token, $this->accountId, $this->userId, (int) $trip['id'], ['details', 'packing', 'budget']);
        $this->assertSame(0, $again['added']['packing'] + $again['added']['costs'] + $again['added']['budget'] + $again['added']['details']);
        $this->assertCount(2, TripService::listPackingItems((int) $trip['id']));
    }

    public function testTheShippedTemplateParsesWithoutNoise(): void
    {
        $d = TripImportService::parse(TripImportService::templateText());

        $this->assertSame([], $d['warnings']);
        $this->assertSame([], $d['destinations']);
        $this->assertSame([], $d['sites']);
        $this->assertSame([], $d['gear']);
        $this->assertSame([], $d['packing']);
        $this->assertSame('Planning', $d['trip']['status']);
    }

    public function testEmptyTextIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TripImportService::stage($this->accountId, 'x', "Just some words\nwith no fields");
    }
}
