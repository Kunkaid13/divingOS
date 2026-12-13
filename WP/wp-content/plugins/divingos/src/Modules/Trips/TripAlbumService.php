<?php

declare(strict_types=1);

namespace DivingOS\Modules\Trips;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\DiveLog\DiveSignatureService;
use DivingOS\Modules\Equipment\EquipmentService;
use DivingOS\Modules\Media\MediaService;
use DivingOS\Modules\Species\SpeciesEncounterService;
use DivingOS\Modules\Species\SpeciesTrackingService;
use DivingOS\Modules\Certifications\CertificationService;

/**
 * Trip Album (albem_spec.md) — Phase 1: Foundation. A read-only
 * presentation layer aggregating existing Trip/Dive/Species/Media data
 * into a single view model. Per the spec's Data Integrity Rules, this
 * class stores nothing new and computes everything from existing records
 * — no TripAlbumDive or similar duplicate model. Later phases add more
 * keys to build()'s returned array as more album sections ship; this
 * phase populates only what the Cover and Expedition Summary need.
 */
final class TripAlbumService
{
    /**
     * The spec's §28 getTripAlbumStatistics() bundle. Built in full now
     * (it's cheap — every figure already has a computed source elsewhere)
     * even though Phase 1's view only surfaces a subset of it; later
     * phases reveal more of this same bundle rather than re-deriving it.
     */
    public static function statistics(int $tripId, int $accountId): array
    {
        $pdo = Connection::pdo();

        $summary = TripService::summary($tripId, $accountId);
        $budget = TripBudgetService::summary($tripId, $accountId);
        $checklist = TripService::planningProgress($tripId);

        $depth = $pdo->prepare(
            'SELECT MAX(max_depth_m) AS max_depth_m, AVG(avg_depth_m) AS avg_depth_m
             FROM dives WHERE trip_id = ? AND account_id = ?'
        );
        $depth->execute([$tripId, $accountId]);
        $depthRow = $depth->fetch();

        // "New species" = species whose account-wide first-ever encounter
        // happened on one of this trip's dives (not merely seen on this
        // trip — genuinely new to the diver's whole collection).
        $newSpecies = $pdo->prepare(
            'SELECT COUNT(*) FROM (
                SELECT se.species_id FROM species_encounters se
                JOIN dives d ON d.id = se.dive_id
                WHERE d.trip_id = ? AND d.account_id = ?
                GROUP BY se.species_id
                HAVING MIN(se.encounter_date) <= (
                    SELECT MIN(se2.encounter_date) FROM species_encounters se2
                    WHERE se2.species_id = se.species_id AND se2.account_id = ?
                )
            ) x'
        );
        $newSpecies->execute([$tripId, $accountId, $accountId]);

        return [
            'totalDives' => $summary['dive_count'],
            'totalBottomTimeMinutes' => $summary['bottom_time_minutes'],
            'uniqueDiveSites' => $summary['sites_visited'],
            'totalSpecies' => $summary['species_encountered'],
            'newSpecies' => (int) $newSpecies->fetchColumn(),
            'mediaCount' => $summary['media_count'],
            'maxDepth' => $depthRow['max_depth_m'] !== null ? (float) $depthRow['max_depth_m'] : null,
            'averageDepth' => $depthRow['avg_depth_m'] !== null ? (float) $depthRow['avg_depth_m'] : null,
            'totalCost' => $summary['total_cost'],
            'plannedCost' => $budget['total_planned'],
            'budgetDifference' => $budget['total_difference'],
            'checklistCompletion' => $checklist['percent'],
        ];
    }

    /** The trip's own photo if one was uploaded, else the earliest photo from any of its dives. */
    /** Also reused by FeedService when a trip is shared to the feed — kept public for that. */
    public static function heroImage(int $tripId, int $accountId): ?array
    {
        $pdo = Connection::pdo();

        $tripPhoto = $pdo->prepare(
            "SELECT id, mime_type FROM media
             WHERE account_id = ? AND entity_type = 'trip' AND entity_id = ? AND mime_type LIKE 'image/%'
             ORDER BY id ASC LIMIT 1"
        );
        $tripPhoto->execute([$accountId, $tripId]);
        $row = $tripPhoto->fetch();
        if ($row) {
            return $row;
        }

        $divePhoto = $pdo->prepare(
            "SELECT m.id, m.mime_type FROM media m
             JOIN dives d ON d.id = m.entity_id AND m.entity_type = 'dive'
             WHERE m.account_id = ? AND d.trip_id = ? AND m.mime_type LIKE 'image/%'
             ORDER BY d.dive_date ASC, m.id ASC LIMIT 1"
        );
        $divePhoto->execute([$accountId, $tripId]);
        $row = $divePhoto->fetch();

        return $row ?: null;
    }

    /**
     * §12 "The Dive Log" — each linked dive as a full card. Reuses
     * DiveService::toDisplay() (unit conversion + SAC/moon, already built
     * for the normal dive show page) plus the same relationship helpers
     * DiveController already calls, so the album can never disagree with
     * a dive's own page about what SAC/conditions/equipment/species it has.
     */
    public static function divesForAlbum(int $tripId, int $accountId, string $system): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM dives WHERE trip_id = ? AND account_id = ? ORDER BY dive_date ASC, dive_number ASC');
        $stmt->execute([$tripId, $accountId]);

        $dives = [];
        foreach ($stmt->fetchAll() as $dive) {
            $diveId = (int) $dive['id'];
            $display = DiveService::toDisplay($dive, $system);
            $display['equipmentUsed'] = EquipmentService::equipmentForDive($diveId, $accountId);
            $display['speciesSeen'] = SpeciesEncounterService::speciesForDive($diveId, $accountId);
            $display['signatures'] = DiveSignatureService::listForDive($diveId, $accountId);
            $display['media'] = MediaService::listForAccount($accountId, 'dive', $diveId, 6);
            $dives[] = $display;
        }

        return $dives;
    }

    /**
     * §08 "Dive Site Atlas" — one profile per real dive_sites row actually
     * dived on this trip (distinct `dives.dive_site_id`), combining the
     * site's own catalogue facts with what actually happened on THIS trip
     * (dive count, deepest dive here, species actually seen here) and,
     * when one exists, the rich pre-trip research captured in
     * TripSiteResearchService (history/conservation/requirements) for the
     * researched candidate that was linked to this real site — closing the
     * loop between planning and what was actually dived, never duplicating
     * either source.
     */
    public static function diveSiteAtlas(int $tripId, int $accountId): array
    {
        $pdo = Connection::pdo();

        $sites = $pdo->prepare(
            'SELECT ds.*,
                    COUNT(d.id) AS trip_dive_count,
                    MAX(d.max_depth_m) AS trip_max_depth_m,
                    MIN(d.dive_date) AS first_dived,
                    MAX(d.dive_date) AS last_dived
             FROM dives d
             JOIN dive_sites ds ON ds.id = d.dive_site_id
             WHERE d.trip_id = ? AND d.account_id = ?
             GROUP BY ds.id
             ORDER BY trip_dive_count DESC, ds.name ASC'
        );
        $sites->execute([$tripId, $accountId]);

        $speciesAtSite = $pdo->prepare(
            'SELECT DISTINCT s.common_name FROM species_encounters se
             JOIN species s ON s.id = se.species_id
             JOIN dives d ON d.id = se.dive_id
             WHERE d.trip_id = ? AND d.dive_site_id = ? AND se.account_id = ?
             ORDER BY s.common_name ASC'
        );

        $research = $pdo->prepare('SELECT * FROM trip_candidate_sites WHERE trip_id = ? AND linked_dive_site_id = ? LIMIT 1');

        $atlas = [];
        foreach ($sites->fetchAll() as $site) {
            $siteId = (int) $site['id'];

            $speciesAtSite->execute([$tripId, $siteId, $accountId]);
            $site['speciesSeen'] = array_column($speciesAtSite->fetchAll(), 'common_name');

            $research->execute([$tripId, $siteId]);
            $site['research'] = $research->fetch() ?: null;

            $atlas[] = $site;
        }

        return $atlas;
    }

    /**
     * §09 "Marine Life Journal" — one card per species actually encountered
     * on this trip, with THIS TRIP's own encounter count/first-sighting
     * alongside the account's lifetime numbers (rarity, new-to-collection),
     * reusing SpeciesTrackingService for personal notes/wanted-status
     * rather than re-deriving it — same "compute from the existing source"
     * rule as everywhere else in this album.
     */
    public static function marineLifeJournal(int $tripId, int $accountId): array
    {
        $pdo = Connection::pdo();

        $onTrip = $pdo->prepare(
            'SELECT s.id, s.common_name, s.scientific_name,
                    COUNT(se.id) AS trip_encounter_count,
                    MIN(se.encounter_date) AS first_seen_this_trip
             FROM species_encounters se
             JOIN species s ON s.id = se.species_id
             JOIN dives d ON d.id = se.dive_id
             WHERE d.trip_id = ? AND d.account_id = ?
             GROUP BY s.id, s.common_name, s.scientific_name
             ORDER BY s.common_name ASC'
        );
        $onTrip->execute([$tripId, $accountId]);
        $species = $onTrip->fetchAll();
        if (empty($species)) {
            return ['cards' => [], 'rareEncounters' => 0, 'targetSpeciesCompleted' => 0];
        }

        $speciesIds = array_column($species, 'id');
        $placeholders = implode(',', array_fill(0, count($speciesIds), '?'));
        $lifetime = $pdo->prepare(
            "SELECT species_id, COUNT(*) AS lifetime_count, MIN(encounter_date) AS lifetime_first
             FROM species_encounters WHERE account_id = ? AND species_id IN ({$placeholders})
             GROUP BY species_id"
        );
        $lifetime->execute([$accountId, ...$speciesIds]);
        $lifetimeById = [];
        foreach ($lifetime->fetchAll() as $row) {
            $lifetimeById[(int) $row['species_id']] = $row;
        }

        $photo = $pdo->prepare("SELECT id FROM media WHERE account_id = ? AND entity_type = 'species' AND entity_id = ? AND mime_type LIKE 'image/%' ORDER BY id ASC LIMIT 1");

        $rareEncounters = 0;
        $targetSpeciesCompleted = 0;
        $cards = [];
        foreach ($species as $row) {
            $speciesId = (int) $row['id'];
            $lifetimeRow = $lifetimeById[$speciesId] ?? null;
            $lifetimeCount = $lifetimeRow ? (int) $lifetimeRow['lifetime_count'] : (int) $row['trip_encounter_count'];
            $isRare = $lifetimeCount === 1;
            $isNew = $lifetimeRow && $lifetimeRow['lifetime_first'] === $row['first_seen_this_trip'];
            $tracking = SpeciesTrackingService::getTracking($speciesId, $accountId);
            $isWanted = (bool) ($tracking['is_wanted'] ?? false);

            if ($isRare) {
                $rareEncounters++;
            }
            if ($isWanted) {
                $targetSpeciesCompleted++;
            }

            $photo->execute([$accountId, $speciesId]);
            $photoId = $photo->fetchColumn();

            $cards[] = [
                'id' => $speciesId,
                'common_name' => $row['common_name'],
                'scientific_name' => $row['scientific_name'],
                'trip_encounter_count' => (int) $row['trip_encounter_count'],
                'lifetime_encounter_count' => $lifetimeCount,
                'first_seen_this_trip' => $row['first_seen_this_trip'],
                'is_new' => $isNew,
                'is_rare' => $isRare,
                'is_target' => $isWanted,
                'notes' => $tracking['notes'] ?? null,
                'photo_media_id' => $photoId !== false ? (int) $photoId : null,
            ];
        }

        return ['cards' => $cards, 'rareEncounters' => $rareEncounters, 'targetSpeciesCompleted' => $targetSpeciesCompleted];
    }

    /**
     * §10 "The Quest" — the primary quest is the trip's own free-text
     * field; side-quest "objectives" are custom items a user added to the
     * Destination & Goals planning section (the seeded default steps like
     * "Pick a destination" are process steps, not objectives, so they're
     * excluded here). No new schema — this *is* the checklist system built
     * for Trip Planning, just read back with an objectives lens.
     */
    public static function questProgress(int $tripId, int $accountId): array
    {
        $items = TripService::listPlanningItems($tripId)['Destination & Goals'] ?? [];
        $defaults = TripService::DEFAULT_PLANNING_ITEMS['Destination & Goals'] ?? [];
        $objectives = array_values(array_filter($items, static fn ($item) => !in_array($item['item_text'], $defaults, true)));

        $done = count(array_filter($objectives, static fn ($item) => (bool) $item['is_done']));
        $total = count($objectives);

        $stats = self::statistics($tripId, $accountId);
        $bucketListStmt = Connection::pdo()->prepare(
            "SELECT COUNT(*) FROM bucket_list_items b
             JOIN dives d ON d.id = b.linked_dive_id
             WHERE b.account_id = ? AND b.status = 'done' AND d.trip_id = ?"
        );
        $bucketListStmt->execute([$accountId, $tripId]);

        return [
            'objectives' => $objectives,
            'done' => $done,
            'total' => $total,
            'percent' => $total > 0 ? round($done / $total * 100) : 0.0,
            'rewards' => [
                'dives' => $stats['totalDives'],
                'newSites' => $stats['uniqueDiveSites'],
                'newSpecies' => $stats['newSpecies'],
                'bucketListCompleted' => (int) $bucketListStmt->fetchColumn(),
            ],
        ];
    }

    /**
     * §03/04 "The Destination" / "Why This Destination" — the trip's own
     * overview fields plus, when any were logged, the candidate-destination
     * comparison from TripDestinationService (built for Trip Planning,
     * reused here unchanged).
     */
    public static function destinationDecision(int $tripId): array
    {
        $options = TripDestinationService::listForTrip($tripId);
        $selected = null;
        foreach ($options as $option) {
            if ($option['is_selected']) {
                $selected = $option;
                break;
            }
        }

        return ['options' => $options, 'selected' => $selected];
    }

    /**
     * §05 "Planning the Journey" — a real dated timeline built from
     * trip_planning_items.completed_at (see the migration adding that
     * column: no fabricated dates, items checked off before it existed
     * simply have none and won't appear), plus per-section checklist
     * progress for the "also display planning checklist progress" bullet.
     */
    public static function planningTimeline(int $tripId): array
    {
        $pdo = Connection::pdo();
        $timeline = $pdo->prepare(
            'SELECT item_text, section, completed_at FROM trip_planning_items
             WHERE trip_id = ? AND completed_at IS NOT NULL ORDER BY completed_at ASC'
        );
        $timeline->execute([$tripId]);

        $grouped = TripService::listPlanningItems($tripId);
        $sectionProgress = [];
        foreach ($grouped as $section => $items) {
            if (empty($items)) {
                continue;
            }
            $done = count(array_filter($items, static fn ($item) => (bool) $item['is_done']));
            $sectionProgress[] = ['section' => $section, 'done' => $done, 'total' => count($items)];
        }

        return ['events' => $timeline->fetchAll(), 'sectionProgress' => $sectionProgress];
    }

    /**
     * §06 "Budget & Funding" — reuses TripBudgetService entirely (built for
     * Trip Planning); the album adds no budget logic of its own.
     */
    public static function budgetReport(array $trip, int $accountId): array
    {
        $tripId = (int) $trip['id'];

        return [
            'budget' => TripBudgetService::summary($tripId, $accountId),
            'savings' => TripBudgetService::savingsPlan($trip, $accountId),
        ];
    }

    /**
     * §11 "The Journey" — the non-diving side of the trip. There's no
     * dated data for a fabricated day-by-day itinerary (accommodation/
     * food/transport are single free-text fields, not dated events), so
     * rather than invent one, this bookends the trip's real dates with the
     * dive dates actually logged and presents the logistics fields as
     * honest descriptive context, not a false timeline.
     */
    public static function journeyStory(array $trip, array $dives): array
    {
        $diveDates = array_values(array_unique(array_column($dives, 'dive_date')));
        sort($diveDates);

        $notes = array_filter([
            'Flights' => trim(implode(' ', array_filter([$trip['airline'], $trip['departure_airport'] && $trip['arrival_airport'] ? "({$trip['departure_airport']} → {$trip['arrival_airport']})" : null]))),
            'Ground transport' => $trip['ground_transport_notes'],
            'Rental vehicle' => $trip['rental_vehicle_notes'],
            'Accommodation' => $trip['accommodation'],
            'Food' => $trip['food_notes'],
            'Local logistics' => $trip['local_logistics_notes'],
        ]);

        return [
            'startDate' => $trip['start_date'],
            'endDate' => $trip['end_date'],
            'diveDates' => $diveDates,
            'notes' => $notes,
        ];
    }

    /**
     * §13 "Expedition Loadout" — equipment actually used on this trip's
     * dives (real dive_equipment links, not a guess), linking back to the
     * account's Equipment inventory per the spec. Also surfaces the
     * pre-trip gear checklist's owned/rent/purchase counts when one
     * exists, closing the same planning-vs-actual loop as the Dive Site
     * Atlas's research callout.
     */
    public static function equipmentLoadout(int $tripId, int $accountId): array
    {
        $pdo = Connection::pdo();
        $used = $pdo->prepare(
            'SELECT DISTINCT e.* FROM dive_equipment de
             JOIN equipment e ON e.id = de.equipment_id
             JOIN dives d ON d.id = de.dive_id
             WHERE d.trip_id = ? AND e.account_id = ?
             ORDER BY e.equipment_type ASC'
        );
        $used->execute([$tripId, $accountId]);

        $gearItems = TripGearService::listForTrip($tripId);
        $gearCounts = ['owned' => 0, 'rent' => 0, 'purchase' => 0];
        foreach ($gearItems as $item) {
            $gearCounts[$item['status']]++;
        }

        return ['usedOnDives' => $used->fetchAll(), 'gearChecklistCounts' => $gearCounts, 'gearChecklistTotal' => count($gearItems)];
    }

    /**
     * §14 "Expedition Conditions" — aggregated straight from the trip's
     * own dive records (averages for numeric fields, the distinct
     * values actually logged for descriptive ones), never a second
     * stored copy of what a dive already has.
     */
    public static function conditionsOverview(array $dives): array
    {
        if (empty($dives)) {
            return ['hasData' => false];
        }

        $avg = static function (array $dives, string $key): ?float {
            $values = array_filter(array_column($dives, $key), static fn ($v) => $v !== null);
            return empty($values) ? null : round(array_sum($values) / count($values), 1);
        };
        $distinctValues = static function (array $dives, string $key): array {
            return array_values(array_unique(array_filter(array_column($dives, $key))));
        };

        return [
            'hasData' => true,
            'avgWaterTemp' => $avg($dives, 'water_temp_display'),
            'avgAirTemp' => $avg($dives, 'air_temp_display'),
            'avgVisibility' => $avg($dives, 'visibility_display'),
            'currents' => $distinctValues($dives, 'current'),
            'swells' => $distinctValues($dives, 'swell'),
            'weather' => $distinctValues($dives, 'weather'),
            'tides' => $distinctValues($dives, 'tide'),
        ];
    }

    /**
     * §15 "Memories & Media" — the trip's own uploaded documents/photos
     * plus everything already fetched per-dive in divesForAlbum() (capped
     * at 6 each there), so this needs no extra queries of its own.
     */
    public static function mediaGallery(int $tripId, int $accountId, array $dives): array
    {
        $tripMedia = MediaService::listForAccount($accountId, 'trip', $tripId, 40);
        $tripPhotos = array_values(array_filter($tripMedia, static fn ($m) => str_starts_with($m['mime_type'], 'image/')));

        $diveGroups = [];
        foreach ($dives as $dive) {
            $photos = array_values(array_filter($dive['media'] ?? [], static fn ($m) => str_starts_with($m['mime_type'], 'image/')));
            if (!empty($photos)) {
                $diveGroups[] = ['dive_number' => $dive['dive_number'], 'dive_id' => $dive['id'], 'dive_date' => $dive['dive_date'], 'photos' => $photos];
            }
        }

        return ['tripPhotos' => $tripPhotos, 'byDive' => $diveGroups];
    }

    /**
     * §16 "Safety & Preparation" — deliberately coarse per the spec's own
     * instruction for this section ("do not expose sensitive information
     * by default") and §31's privacy rules: statuses and booleans only,
     * never policy/certification numbers or exact expiry-adjacent details.
     * Certification status reuses CertificationService's own expiry-tier
     * definition so this can never disagree with the Certifications page.
     */
    /**
     * $privacy is the spec's §31 AlbumPrivacySettings — showInsuranceDetails/
     * showEmergencyDetails/showTravelDocumentDetails, all defaulting false.
     * With every flag off (the default, and the only behavior Phase 6 had),
     * this returns exactly what it always did — no policy numbers, no exact
     * amounts, no exact document dates. Flipping a flag reveals only that
     * one category's specific details, nothing else.
     */
    public static function safetySummary(array $trip, int $accountId, array $privacy = []): array
    {
        $certCounts = ['Valid' => 0, 'Expiring soon' => 0, 'Expired' => 0, 'No expiry' => 0];
        foreach (CertificationService::listForAccount($accountId) as $cert) {
            $status = CertificationService::expiryStatusFor($cert['expiry_date']);
            $certCounts[$status['label']]++;
        }

        // Nullable BOOLEAN columns come back from PDO as "0"/"1" strings, not real
        // PHP booleans — cast explicitly (same pattern used throughout this app)
        // while preserving a genuine NULL as "never set", not false.
        $tribool = static fn ($v) => $v === null ? null : (bool) $v;

        $showInsurance = !empty($privacy['showInsuranceDetails']);
        $showEmergency = !empty($privacy['showEmergencyDetails']);
        $showDocs = !empty($privacy['showTravelDocumentDetails']);

        return [
            'danActive' => $tribool($trip['dan_membership_active']),
            'danCoverageType' => $trip['dan_coverage_type'],
            'hasTravelInsurance' => !empty($trip['travel_insurance_provider']),
            'insuranceProvider' => $showInsurance ? $trip['travel_insurance_provider'] : null,
            'insurancePolicyNumber' => $showInsurance ? $trip['insurance_policy_number'] : null,
            'insuranceCoverageDates' => $showInsurance ? $trip['insurance_coverage_dates'] : null,
            'passportValid' => $tribool($trip['passport_valid']),
            'passportExpiry' => $showDocs ? $trip['passport_expiry'] : null,
            'visaRequired' => $tribool($trip['visa_required']),
            'visaStatus' => $trip['visa_status'],
            'visaDeadline' => $showDocs ? $trip['visa_deadline'] : null,
            'emergencyFundAvailable' => !empty($trip['emergency_fund_amount']),
            'emergencyFundAmount' => $showEmergency ? $trip['emergency_fund_amount'] : null,
            'backupPaymentMethod' => $showEmergency ? $trip['backup_payment_method'] : null,
            'certificationCounts' => array_filter($certCounts),
            'privacy' => ['showInsuranceDetails' => $showInsurance, 'showEmergencyDetails' => $showEmergency, 'showTravelDocumentDetails' => $showDocs],
        ];
    }

    /**
     * §17 "Expedition Debrief" — the stored narrative fields plus the same
     * already-computed outcomes shown on the trip's own show page (dives/
     * sites/species/checklist/budget), so the debrief can't disagree with it.
     */
    public static function debrief(array $trip, array $statistics, array $budgetReport, array $planning): array
    {
        $checklistDone = array_sum(array_column($planning['sectionProgress'], 'done'));
        $checklistTotal = array_sum(array_column($planning['sectionProgress'], 'total'));

        return [
            'bestDive' => $trip['best_dive_notes'],
            'worstChallenge' => $trip['worst_challenge_notes'],
            'lessonsLearned' => $trip['lessons_learned'],
            'finalRating' => $trip['final_rating'] !== null ? (int) $trip['final_rating'] : null,
            'wouldReturn' => $trip['would_return'] === null ? null : (bool) $trip['would_return'],
            'divesCompleted' => $statistics['totalDives'],
            'sitesVisited' => $statistics['uniqueDiveSites'],
            'speciesEncountered' => $statistics['totalSpecies'],
            'checklistDone' => $checklistDone,
            'checklistTotal' => $checklistTotal,
            'budgetDifference' => $budgetReport['budget']['total_difference'],
        ];
    }

    /** §18 "The Next Horizon" — the account's next upcoming trip, if one exists, purely so the album can link forward to it. */
    public static function nextHorizon(int $tripId, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT id, name, destination, start_date FROM trips
             WHERE account_id = ? AND id != ? AND start_date IS NOT NULL AND start_date > CURDATE()
             ORDER BY start_date ASC LIMIT 1"
        );
        $stmt->execute([$accountId, $tripId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Phase 1-7 (full album): every section. $privacy is the §31 AlbumPrivacySettings (all default false). Null if the trip doesn't exist/isn't owned by this account. */
    public static function build(int $tripId, int $accountId, array $user, array $privacy = []): ?array
    {
        $trip = TripService::find($tripId, $accountId);
        if ($trip === null) {
            return null;
        }
        $system = $user['measurement_system'] ?? 'metric';
        $dives = self::divesForAlbum($tripId, $accountId, $system);
        $statistics = self::statistics($tripId, $accountId);
        $planning = self::planningTimeline($tripId);
        $budgetReport = self::budgetReport($trip, $accountId);

        return [
            'trip' => $trip,
            'statistics' => $statistics,
            'diverName' => $user['name'] ?? null,
            'measurementSystem' => $system,
            'heroImage' => self::heroImage($tripId, $accountId),
            'dives' => $dives,
            'diveSiteAtlas' => self::diveSiteAtlas($tripId, $accountId),
            'marineLife' => self::marineLifeJournal($tripId, $accountId),
            'quest' => self::questProgress($tripId, $accountId),
            'destination' => self::destinationDecision($tripId),
            'planning' => $planning,
            'budgetReport' => $budgetReport,
            'journey' => self::journeyStory($trip, $dives),
            'loadout' => self::equipmentLoadout($tripId, $accountId),
            'conditions' => self::conditionsOverview($dives),
            'gallery' => self::mediaGallery($tripId, $accountId, $dives),
            'safety' => self::safetySummary($trip, $accountId, $privacy),
            'debrief' => self::debrief($trip, $statistics, $budgetReport, $planning),
            'nextHorizon' => self::nextHorizon($tripId, $accountId),
        ];
    }
}
