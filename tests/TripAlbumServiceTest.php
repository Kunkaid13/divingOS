<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Trips\TripAlbumService;
use DivingOS\Modules\Trips\TripBudgetService;
use DivingOS\Modules\Trips\TripDestinationService;
use DivingOS\Modules\Trips\TripService;
use PHPUnit\Framework\TestCase;

/** Trip Album (albem_spec.md) Phase 1 — data aggregation and statistics. */
final class TripAlbumServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $tripIds = [];
    private array $diveIds = [];
    private array $speciesIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'album+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare("INSERT INTO users (email, password_hash, name, measurement_system, created_at) VALUES (?, ?, 'Album Tester', 'metric', NOW())")
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT)]);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->speciesIds as $id) {
            $pdo->prepare('DELETE FROM species_encounters WHERE species_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM species WHERE id = ?')->execute([$id]);
        }
        foreach ($this->diveIds as $id) {
            $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$id]);
        }
        foreach ($this->tripIds as $id) {
            $pdo->prepare('DELETE FROM trips WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    private function user(): array
    {
        return ['name' => 'Album Tester', 'measurement_system' => 'metric'];
    }

    public function test_build_returns_null_for_unknown_or_foreign_trip(): void
    {
        $this->assertNull(TripAlbumService::build(999999, $this->accountId, $this->user()));
    }

    public function test_build_on_an_empty_trip_returns_zeroed_statistics(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Blank Slate']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $album = TripAlbumService::build($tripId, $this->accountId, $this->user());

        $this->assertNotNull($album);
        $this->assertSame('Blank Slate', $album['trip']['name']);
        $this->assertSame(0, $album['statistics']['totalDives']);
        $this->assertSame(0, $album['statistics']['newSpecies']);
        $this->assertNull($album['statistics']['maxDepth']);
        $this->assertNull($album['heroImage']);
        $this->assertSame('Album Tester', $album['diverName']);
    }

    public function test_statistics_computes_depth_bottom_time_and_sites_from_linked_dives(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Reef Run']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $pdo->prepare(
            "INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, max_depth_m, avg_depth_m, duration_minutes, created_at)
             VALUES (?, ?, '2026-02-01', 'Site A', ?, 30.0, 18.0, 45, NOW())"
        )->execute([$this->accountId, $this->userId, $tripId]);
        $this->diveIds[] = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, max_depth_m, avg_depth_m, duration_minutes, created_at)
             VALUES (?, ?, '2026-02-02', 'Site B', ?, 20.0, 12.0, 55, NOW())"
        )->execute([$this->accountId, $this->userId, $tripId]);
        $this->diveIds[] = (int) $pdo->lastInsertId();

        $stats = TripAlbumService::statistics($tripId, $this->accountId);

        $this->assertSame(2, $stats['totalDives']);
        $this->assertSame(100, $stats['totalBottomTimeMinutes']);
        $this->assertSame(30.0, $stats['maxDepth']);
        $this->assertSame(15.0, $stats['averageDepth']);
    }

    public function test_new_species_only_counts_the_accounts_first_ever_sighting(): void
    {
        $pdo = Connection::pdo();

        $earlierTrip = TripService::create($this->accountId, $this->userId, ['name' => 'Earlier Trip']);
        $earlierTripId = (int) $earlierTrip['id'];
        $this->tripIds[] = $earlierTripId;

        $laterTrip = TripService::create($this->accountId, $this->userId, ['name' => 'Later Trip']);
        $laterTripId = (int) $laterTrip['id'];
        $this->tripIds[] = $laterTripId;

        $pdo->prepare("INSERT INTO species (account_id, common_name, created_at) VALUES (?, 'Turtle', NOW())")->execute([$this->accountId]);
        $seenBeforeId = (int) $pdo->lastInsertId();
        $this->speciesIds[] = $seenBeforeId;

        $pdo->prepare("INSERT INTO species (account_id, common_name, created_at) VALUES (?, 'Nudibranch', NOW())")->execute([$this->accountId]);
        $brandNewId = (int) $pdo->lastInsertId();
        $this->speciesIds[] = $brandNewId;

        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, created_at) VALUES (?, ?, '2026-01-01', 'Old Site', ?, NOW())")
            ->execute([$this->accountId, $this->userId, $earlierTripId]);
        $earlierDiveId = (int) $pdo->lastInsertId();
        $this->diveIds[] = $earlierDiveId;

        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, created_at) VALUES (?, ?, '2026-03-01', 'New Site', ?, NOW())")
            ->execute([$this->accountId, $this->userId, $laterTripId]);
        $laterDiveId = (int) $pdo->lastInsertId();
        $this->diveIds[] = $laterDiveId;

        // Turtle was first seen on the earlier trip, then seen again on the later trip — not "new" there.
        $pdo->prepare('INSERT INTO species_encounters (species_id, account_id, dive_id, encounter_date, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$seenBeforeId, $this->accountId, $earlierDiveId, '2026-01-01']);
        $pdo->prepare('INSERT INTO species_encounters (species_id, account_id, dive_id, encounter_date, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$seenBeforeId, $this->accountId, $laterDiveId, '2026-03-01']);

        // Nudibranch is seen for the very first time on the later trip — genuinely new there.
        $pdo->prepare('INSERT INTO species_encounters (species_id, account_id, dive_id, encounter_date, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$brandNewId, $this->accountId, $laterDiveId, '2026-03-01']);

        $earlierStats = TripAlbumService::statistics($earlierTripId, $this->accountId);
        $laterStats = TripAlbumService::statistics($laterTripId, $this->accountId);

        $this->assertSame(1, $earlierStats['totalSpecies']);
        $this->assertSame(1, $earlierStats['newSpecies']);

        $this->assertSame(2, $laterStats['totalSpecies']);
        $this->assertSame(1, $laterStats['newSpecies']); // only the nudibranch, not the re-sighted turtle
    }

    public function test_statistics_includes_budget_and_checklist_figures(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Budget Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        TripBudgetService::setCategory($tripId, $this->accountId, 'Flights', '1000');
        TripService::addCost($tripId, $this->accountId, ['category' => 'Flights', 'amount' => '1100']);

        $stats = TripAlbumService::statistics($tripId, $this->accountId);

        $this->assertSame(1000.0, $stats['plannedCost']);
        $this->assertSame(100.0, $stats['budgetDifference']);
        $this->assertSame(0.0, $stats['checklistCompletion']); // freshly seeded checklist, nothing checked off yet
    }

    public function test_dives_for_album_includes_computed_sac_and_moon_and_relationships(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Log Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $pdo->prepare(
            "INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, max_depth_m, avg_depth_m,
                duration_minutes, cylinder_size, cylinder_unit, start_pressure_bar, end_pressure_bar, notes, created_at)
             VALUES (?, ?, '2026-04-01', 'Reef', ?, 25.0, 15.0, 40, 12.0, 'liter', 200.0, 80.0, 'Great viz today', NOW())"
        )->execute([$this->accountId, $this->userId, $tripId]);
        $diveId = (int) $pdo->lastInsertId();
        $this->diveIds[] = $diveId;

        $pdo->prepare("INSERT INTO species (account_id, common_name, created_at) VALUES (?, 'Clownfish', NOW())")->execute([$this->accountId]);
        $speciesId = (int) $pdo->lastInsertId();
        $this->speciesIds[] = $speciesId;
        $pdo->prepare('INSERT INTO species_encounters (species_id, account_id, dive_id, encounter_date, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$speciesId, $this->accountId, $diveId, '2026-04-01']);

        $dives = TripAlbumService::divesForAlbum($tripId, $this->accountId, 'metric');

        $this->assertCount(1, $dives);
        $dive = $dives[0];
        $this->assertSame('Great viz today', $dive['notes']);
        $this->assertNotNull($dive['sac_lpm']); // (200-80)*12 / ((15/10)+1) / 40
        $this->assertNotNull($dive['moon']);
        $this->assertSame('Clownfish', $dive['speciesSeen'][0]['common_name']);
        $this->assertSame([], $dive['equipmentUsed']);
    }

    public function test_dive_site_atlas_aggregates_trip_stats_and_links_research(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Atlas Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $pdo->prepare("INSERT INTO dive_sites (account_id, name, country, site_type, created_at) VALUES (?, 'Blue Hole', 'Testland', 'Wall', NOW())")
            ->execute([$this->accountId]);
        $siteId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, dive_site_id, trip_id, max_depth_m, created_at)
             VALUES (?, ?, '2026-05-01', 'Blue Hole', ?, ?, 32.0, NOW())"
        )->execute([$this->accountId, $this->userId, $siteId, $tripId]);
        $dive1 = (int) $pdo->lastInsertId();
        $this->diveIds[] = $dive1;

        $pdo->prepare(
            "INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, dive_site_id, trip_id, max_depth_m, created_at)
             VALUES (?, ?, '2026-05-03', 'Blue Hole', ?, ?, 28.0, NOW())"
        )->execute([$this->accountId, $this->userId, $siteId, $tripId]);
        $dive2 = (int) $pdo->lastInsertId();
        $this->diveIds[] = $dive2;

        $pdo->prepare("INSERT INTO species (account_id, common_name, created_at) VALUES (?, 'Reef Shark', NOW())")->execute([$this->accountId]);
        $speciesId = (int) $pdo->lastInsertId();
        $this->speciesIds[] = $speciesId;
        $pdo->prepare('INSERT INTO species_encounters (species_id, account_id, dive_id, encounter_date, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$speciesId, $this->accountId, $dive1, '2026-05-01']);

        // A pre-trip research row linked to this real site should surface as "field notes".
        $pdo->prepare(
            "INSERT INTO trip_candidate_sites (trip_id, name, linked_dive_site_id, site_history, conservation_status, created_at)
             VALUES (?, 'Blue Hole', ?, 'Formed by an ancient sinkhole collapse.', 'Marine Protected Area', NOW())"
        )->execute([$tripId, $siteId]);

        $atlas = TripAlbumService::diveSiteAtlas($tripId, $this->accountId);

        $this->assertCount(1, $atlas);
        $site = $atlas[0];
        $this->assertSame('Blue Hole', $site['name']);
        $this->assertSame(2, (int) $site['trip_dive_count']);
        $this->assertSame(32.0, (float) $site['trip_max_depth_m']);
        $this->assertSame('2026-05-01', $site['first_dived']);
        $this->assertSame('2026-05-03', $site['last_dived']);
        $this->assertSame(['Reef Shark'], $site['speciesSeen']);
        $this->assertNotNull($site['research']);
        $this->assertSame('Formed by an ancient sinkhole collapse.', $site['research']['site_history']);

        $pdo->prepare('DELETE FROM trip_candidate_sites WHERE trip_id = ?')->execute([$tripId]);
        $pdo->prepare('DELETE FROM dive_sites WHERE id = ?')->execute([$siteId]);
    }

    public function test_marine_life_journal_flags_new_rare_and_target_species(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Marine Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, created_at) VALUES (?, ?, '2026-06-01', 'Site', ?, NOW())")
            ->execute([$this->accountId, $this->userId, $tripId]);
        $diveId = (int) $pdo->lastInsertId();
        $this->diveIds[] = $diveId;

        // A brand-new, once-only sighting — should be flagged both New and Rare.
        $pdo->prepare("INSERT INTO species (account_id, common_name, scientific_name, created_at) VALUES (?, 'Ghost Pipefish', 'Solenostomus', NOW())")
            ->execute([$this->accountId]);
        $rareId = (int) $pdo->lastInsertId();
        $this->speciesIds[] = $rareId;
        $pdo->prepare('INSERT INTO species_encounters (species_id, account_id, dive_id, encounter_date, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$rareId, $this->accountId, $diveId, '2026-06-01']);

        // A species the diver marked "Wanted" beforehand, already seen once before, and seen again here —
        // target species, but with 2 lifetime encounters it should NOT also count as rare.
        $pdo->prepare("INSERT INTO species (account_id, common_name, created_at) VALUES (?, 'Hammerhead Shark', NOW())")->execute([$this->accountId]);
        $targetId = (int) $pdo->lastInsertId();
        $this->speciesIds[] = $targetId;
        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, created_at) VALUES (?, ?, '2026-01-01', 'Earlier Site', NOW())")
            ->execute([$this->accountId, $this->userId]);
        $earlierDiveId = (int) $pdo->lastInsertId();
        $this->diveIds[] = $earlierDiveId;
        $pdo->prepare('INSERT INTO species_encounters (species_id, account_id, dive_id, encounter_date, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$targetId, $this->accountId, $earlierDiveId, '2026-01-01']);
        $pdo->prepare('INSERT INTO species_encounters (species_id, account_id, dive_id, encounter_date, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$targetId, $this->accountId, $diveId, '2026-06-01']);
        \DivingOS\Modules\Species\SpeciesTrackingService::toggleWanted($targetId, $this->accountId);

        $journal = TripAlbumService::marineLifeJournal($tripId, $this->accountId);

        $this->assertCount(2, $journal['cards']);
        $this->assertSame(1, $journal['rareEncounters']);
        $this->assertSame(1, $journal['targetSpeciesCompleted']);

        $byName = [];
        foreach ($journal['cards'] as $card) {
            $byName[$card['common_name']] = $card;
        }
        $this->assertTrue($byName['Ghost Pipefish']['is_new']);
        $this->assertTrue($byName['Ghost Pipefish']['is_rare']);
        $this->assertTrue($byName['Hammerhead Shark']['is_target']);
        $this->assertFalse($byName['Hammerhead Shark']['is_rare']);
        $this->assertFalse($byName['Hammerhead Shark']['is_new']);
    }

    public function test_quest_progress_reads_custom_objectives_and_computes_rewards(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Quest Trip', 'primary_quest' => 'Find the wreck.']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        // Default seeded planning items shouldn't count as objectives.
        $before = TripAlbumService::questProgress($tripId, $this->accountId);
        $this->assertSame(0, $before['total']);

        $obj1 = TripService::addPlanningItem($tripId, 'Destination & Goals', 'See a hammerhead shark');
        $obj2 = TripService::addPlanningItem($tripId, 'Destination & Goals', 'Complete a wreck dive');
        TripService::togglePlanningItem((int) $obj1['id'], $tripId);

        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, dive_site_id, created_at) VALUES (?, ?, '2026-07-01', 'Site', ?, NULL, NOW())")
            ->execute([$this->accountId, $this->userId, $tripId]);
        $diveId = (int) $pdo->lastInsertId();
        $this->diveIds[] = $diveId;

        $pdo->prepare("INSERT INTO bucket_list_items (account_id, title, category, status, linked_dive_id, achieved_at, created_at) VALUES (?, 'Dive a wreck', 'Wreck', 'done', ?, NOW(), NOW())")
            ->execute([$this->accountId, $diveId]);
        $bucketId = (int) $pdo->lastInsertId();

        $quest = TripAlbumService::questProgress($tripId, $this->accountId);

        $this->assertSame(2, $quest['total']);
        $this->assertSame(1, $quest['done']);
        $this->assertSame(50.0, $quest['percent']);
        $this->assertSame(1, $quest['rewards']['dives']);
        $this->assertSame(1, $quest['rewards']['bucketListCompleted']);

        $pdo->prepare('DELETE FROM bucket_list_items WHERE id = ?')->execute([$bucketId]);
    }

    public function test_destination_decision_surfaces_the_selected_option(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Destination Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        TripDestinationService::add($tripId, ['name' => 'Raja Ampat', 'dive_quality_rating' => '10']);
        $chosen = TripDestinationService::add($tripId, ['name' => 'Cozumel', 'dive_quality_rating' => '8']);
        TripDestinationService::select((int) $chosen['id'], $tripId);

        $decision = TripAlbumService::destinationDecision($tripId);

        $this->assertCount(2, $decision['options']);
        $this->assertNotNull($decision['selected']);
        $this->assertSame('Cozumel', $decision['selected']['name']);
    }

    public function test_planning_timeline_only_includes_items_with_a_real_completion_date(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Timeline Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $item = TripService::addPlanningItem($tripId, 'Research', 'Book the liveaboard');
        $this->assertNull($item['completed_at']);

        // Untouched, still-unchecked default items shouldn't appear on the timeline.
        $before = TripAlbumService::planningTimeline($tripId);
        $this->assertSame([], $before['events']);
        $this->assertNotEmpty($before['sectionProgress']);

        TripService::togglePlanningItem((int) $item['id'], $tripId);
        $after = TripAlbumService::planningTimeline($tripId);

        $this->assertCount(1, $after['events']);
        $this->assertSame('Book the liveaboard', $after['events'][0]['item_text']);
        $this->assertNotNull($after['events'][0]['completed_at']);

        // Unchecking clears the completion date again — it's genuinely no longer complete.
        TripService::togglePlanningItem((int) $item['id'], $tripId);
        $cleared = TripAlbumService::planningTimeline($tripId);
        $this->assertSame([], $cleared['events']);
    }

    public function test_budget_report_reuses_trip_budget_service_unchanged(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Budget Report Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        TripBudgetService::setCategory($tripId, $this->accountId, 'Flights', '900');
        TripService::addCost($tripId, $this->accountId, ['category' => 'Flights', 'amount' => '950']);
        TripService::updateSavings($tripId, $this->accountId, '300');

        $fresh = TripService::find($tripId, $this->accountId);
        $report = TripAlbumService::budgetReport($fresh, $this->accountId);

        $this->assertSame(900.0, $report['budget']['total_planned']);
        $this->assertSame(950.0, $report['budget']['total_actual']);
        $this->assertSame(300.0, $report['savings']['current_savings']);
    }

    public function test_journey_story_bookends_with_trip_dates_and_dive_dates(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, [
            'name' => 'Journey Trip', 'start_date' => '2026-06-01', 'end_date' => '2026-06-10',
            'accommodation' => 'Beachfront bungalow.',
        ]);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, created_at) VALUES (?, ?, '2026-06-03', 'Site', ?, NOW())")
            ->execute([$this->accountId, $this->userId, $tripId]);
        $this->diveIds[] = (int) $pdo->lastInsertId();

        $fresh = TripService::find($tripId, $this->accountId);
        $dives = TripAlbumService::divesForAlbum($tripId, $this->accountId, 'metric');
        $journey = TripAlbumService::journeyStory($fresh, $dives);

        $this->assertSame('2026-06-01', $journey['startDate']);
        $this->assertSame('2026-06-10', $journey['endDate']);
        $this->assertSame(['2026-06-03'], $journey['diveDates']);
        $this->assertSame('Beachfront bungalow.', $journey['notes']['Accommodation']);
        $this->assertArrayNotHasKey('Food', $journey['notes']); // never filled in — shouldn't appear as an empty label
    }

    public function test_equipment_loadout_reflects_gear_actually_used_on_dives(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Loadout Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $pdo->prepare('INSERT INTO equipment (account_id, equipment_type, manufacturer, model, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
            ->execute([$this->accountId, 'Wetsuit', 'Oneill', '5mm', 'Active']);
        $equipmentId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, created_at) VALUES (?, ?, '2026-06-01', 'Site', ?, NOW())")
            ->execute([$this->accountId, $this->userId, $tripId]);
        $diveId = (int) $pdo->lastInsertId();
        $this->diveIds[] = $diveId;

        $pdo->prepare('INSERT INTO dive_equipment (dive_id, equipment_id, created_at) VALUES (?, ?, NOW())')->execute([$diveId, $equipmentId]);

        $loadout = TripAlbumService::equipmentLoadout($tripId, $this->accountId);

        $this->assertCount(1, $loadout['usedOnDives']);
        $this->assertSame('Wetsuit', $loadout['usedOnDives'][0]['equipment_type']);

        $pdo->prepare('DELETE FROM dive_equipment WHERE dive_id = ?')->execute([$diveId]);
        $pdo->prepare('DELETE FROM equipment WHERE id = ?')->execute([$equipmentId]);
    }

    public function test_conditions_overview_averages_numeric_fields_and_lists_distinct_descriptive_ones(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Conditions Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $pdo->prepare(
            "INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, water_temp_c, current, created_at)
             VALUES (?, ?, '2026-06-01', 'Site A', ?, 24.0, 'Mild', NOW())"
        )->execute([$this->accountId, $this->userId, $tripId]);
        $this->diveIds[] = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, water_temp_c, current, created_at)
             VALUES (?, ?, '2026-06-02', 'Site B', ?, 26.0, 'Mild', NOW())"
        )->execute([$this->accountId, $this->userId, $tripId]);
        $this->diveIds[] = (int) $pdo->lastInsertId();

        $dives = TripAlbumService::divesForAlbum($tripId, $this->accountId, 'metric');
        $conditions = TripAlbumService::conditionsOverview($dives);

        $this->assertTrue($conditions['hasData']);
        $this->assertSame(25.0, $conditions['avgWaterTemp']);
        $this->assertSame(['Mild'], $conditions['currents']); // duplicate value collapses to one
    }

    public function test_media_gallery_groups_trip_and_dive_photos_separately(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Gallery Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $pdo->prepare(
            "INSERT INTO media (owner_user_id, account_id, entity_type, entity_id, disk, path, original_filename, mime_type, size_bytes, created_at)
             VALUES (?, ?, 'trip', ?, 'local', 'a.jpg', 'a.jpg', 'image/jpeg', 100, NOW())"
        )->execute([$this->userId, $this->accountId, $tripId]);
        $tripMediaId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, created_at) VALUES (?, ?, '2026-06-01', 'Site', ?, NOW())")
            ->execute([$this->accountId, $this->userId, $tripId]);
        $diveId = (int) $pdo->lastInsertId();
        $this->diveIds[] = $diveId;

        $pdo->prepare(
            "INSERT INTO media (owner_user_id, account_id, entity_type, entity_id, disk, path, original_filename, mime_type, size_bytes, created_at)
             VALUES (?, ?, 'dive', ?, 'local', 'b.jpg', 'b.jpg', 'image/jpeg', 100, NOW())"
        )->execute([$this->userId, $this->accountId, $diveId]);
        $diveMediaId = (int) $pdo->lastInsertId();

        $dives = TripAlbumService::divesForAlbum($tripId, $this->accountId, 'metric');
        $gallery = TripAlbumService::mediaGallery($tripId, $this->accountId, $dives);

        $this->assertCount(1, $gallery['tripPhotos']);
        $this->assertSame($tripMediaId, (int) $gallery['tripPhotos'][0]['id']);
        $this->assertCount(1, $gallery['byDive']);
        $this->assertSame($diveMediaId, (int) $gallery['byDive'][0]['photos'][0]['id']);

        $pdo->prepare('DELETE FROM media WHERE id IN (?, ?)')->execute([$tripMediaId, $diveMediaId]);
    }

    public function test_safety_summary_is_coarse_never_exposing_policy_or_reference_numbers(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, [
            'name' => 'Safety Trip', 'dan_membership_active' => '1', 'dan_coverage_type' => 'DiveMaster',
            'travel_insurance_provider' => 'World Nomads', 'insurance_policy_number' => 'SECRET-12345',
            'passport_valid' => '1', 'visa_required' => '1', 'visa_status' => 'Approved',
            'emergency_fund_amount' => '500',
        ]);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $fresh = TripService::find($tripId, $this->accountId);
        $safety = TripAlbumService::safetySummary($fresh, $this->accountId);

        $this->assertTrue($safety['danActive']);
        $this->assertSame('DiveMaster', $safety['danCoverageType']);
        $this->assertTrue($safety['hasTravelInsurance']);
        $this->assertTrue($safety['passportValid']);
        $this->assertTrue($safety['visaRequired']);
        $this->assertSame('Approved', $safety['visaStatus']);
        $this->assertTrue($safety['emergencyFundAvailable']);
        // The sensitive policy number itself must never appear in the bundle.
        $this->assertStringNotContainsString('SECRET-12345', json_encode($safety));
    }

    public function test_debrief_reuses_the_same_computed_figures_as_the_trip_page(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, [
            'name' => 'Debrief Trip', 'best_dive_notes' => 'The wall dive.', 'final_rating' => '5', 'would_return' => '1',
        ]);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $fresh = TripService::find($tripId, $this->accountId);
        $stats = TripAlbumService::statistics($tripId, $this->accountId);
        $budget = TripAlbumService::budgetReport($fresh, $this->accountId);
        $planning = TripAlbumService::planningTimeline($tripId);

        $debrief = TripAlbumService::debrief($fresh, $stats, $budget, $planning);

        $this->assertSame('The wall dive.', $debrief['bestDive']);
        $this->assertSame(5, $debrief['finalRating']);
        $this->assertTrue($debrief['wouldReturn']);
        $this->assertSame($stats['totalDives'], $debrief['divesCompleted']);
        $this->assertSame($budget['budget']['total_difference'], $debrief['budgetDifference']);
    }

    public function test_next_horizon_finds_the_soonest_future_trip_excluding_itself(): void
    {
        $past = TripService::create($this->accountId, $this->userId, ['name' => 'Past Trip', 'start_date' => '2020-01-01']);
        $this->tripIds[] = (int) $past['id'];

        $current = TripService::create($this->accountId, $this->userId, ['name' => 'Current Trip']);
        $currentId = (int) $current['id'];
        $this->tripIds[] = $currentId;

        $farFuture = TripService::create($this->accountId, $this->userId, ['name' => 'Far Future Trip', 'start_date' => '2099-06-01']);
        $this->tripIds[] = (int) $farFuture['id'];

        $nearFuture = TripService::create($this->accountId, $this->userId, ['name' => 'Near Future Trip', 'start_date' => '2099-01-01']);
        $this->tripIds[] = (int) $nearFuture['id'];

        $horizon = TripAlbumService::nextHorizon($currentId, $this->accountId);

        $this->assertNotNull($horizon);
        $this->assertSame('Near Future Trip', $horizon['name']);
    }

    public function test_next_horizon_is_null_when_no_future_trip_exists(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Only Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $this->assertNull(TripAlbumService::nextHorizon($tripId, $this->accountId));
    }

    public function test_privacy_settings_default_to_hiding_every_sensitive_detail(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, [
            'name' => 'Privacy Default Trip',
            'travel_insurance_provider' => 'World Nomads', 'insurance_policy_number' => 'POLICY-1',
            'insurance_coverage_dates' => '2026-01-01 to 2026-02-01',
            'emergency_fund_amount' => '500', 'backup_payment_method' => 'Backup card in room safe',
            'passport_expiry' => '2030-01-01', 'visa_required' => '1', 'visa_deadline' => '2026-01-15',
        ]);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $fresh = TripService::find($tripId, $this->accountId);
        $safety = TripAlbumService::safetySummary($fresh, $this->accountId); // no $privacy arg — must default safe

        $this->assertNull($safety['insurancePolicyNumber']);
        $this->assertNull($safety['insuranceCoverageDates']);
        $this->assertNull($safety['emergencyFundAmount']);
        $this->assertNull($safety['backupPaymentMethod']);
        $this->assertNull($safety['passportExpiry']);
        $this->assertNull($safety['visaDeadline']);
        // But the coarse, always-safe facts still come through.
        $this->assertTrue($safety['hasTravelInsurance']);
        $this->assertTrue($safety['emergencyFundAvailable']);
    }

    public function test_privacy_settings_reveal_only_the_categories_explicitly_opted_into(): void
    {
        $trip = TripService::create($this->accountId, $this->userId, [
            'name' => 'Privacy Opt-in Trip',
            'travel_insurance_provider' => 'World Nomads', 'insurance_policy_number' => 'POLICY-2',
            'emergency_fund_amount' => '750', 'passport_expiry' => '2030-01-01',
        ]);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $fresh = TripService::find($tripId, $this->accountId);
        $safety = TripAlbumService::safetySummary($fresh, $this->accountId, ['showInsuranceDetails' => true]);

        $this->assertSame('POLICY-2', $safety['insurancePolicyNumber']);
        // Opting into insurance details shouldn't also reveal emergency/document details.
        $this->assertNull($safety['emergencyFundAmount']);
        $this->assertNull($safety['passportExpiry']);
    }

    public function test_hero_image_falls_back_to_a_dive_photo_when_no_trip_photo_exists(): void
    {
        $pdo = Connection::pdo();
        $trip = TripService::create($this->accountId, $this->userId, ['name' => 'Photo Trip']);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, trip_id, created_at) VALUES (?, ?, '2026-01-01', 'Site', ?, NOW())")
            ->execute([$this->accountId, $this->userId, $tripId]);
        $diveId = (int) $pdo->lastInsertId();
        $this->diveIds[] = $diveId;

        $pdo->prepare(
            "INSERT INTO media (owner_user_id, account_id, entity_type, entity_id, disk, path, original_filename, mime_type, size_bytes, created_at)
             VALUES (?, ?, 'dive', ?, 'local', 'x.jpg', 'x.jpg', 'image/jpeg', 100, NOW())"
        )->execute([$this->userId, $this->accountId, $diveId]);
        $mediaId = (int) $pdo->lastInsertId();

        $album = TripAlbumService::build($tripId, $this->accountId, $this->user());
        $this->assertNotNull($album['heroImage']);
        $this->assertSame($mediaId, (int) $album['heroImage']['id']);

        $pdo->prepare('DELETE FROM media WHERE id = ?')->execute([$mediaId]);
    }
}
