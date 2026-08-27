<?php

declare(strict_types=1);

namespace DivingOS\Modules\Statistics;

use DivingOS\Core\Database\Connection;
use DivingOS\Core\Support\Units;
use DivingOS\Modules\Certifications\CertificationService;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\Equipment\EquipmentService;
use DivingOS\Modules\Goals\GoalService;
use DivingOS\Modules\Species\SpeciesTrackingService;

/**
 * Statistics & Analytics (brief §18) — every figure here is computed live
 * from existing tables, nothing new is stored. Reuses the same services
 * every other module already exposes (Equipment's dive_count subquery,
 * Certifications' expiry-status computation, Goals' progress computation,
 * Species' catalogue stats) rather than re-deriving them a second way,
 * so this can never disagree with what those modules show on their own
 * pages.
 */
final class StatisticsService
{
    public static function overview(int $accountId, string $measurementSystem): array
    {
        return [
            'totals' => self::totals($accountId, $measurementSystem),
            'longest_dive' => self::longestDive($accountId),
            'deepest_dive' => self::deepestDive($accountId, $measurementSystem),
            'sites_visited' => self::sitesVisited($accountId),
            'countries_visited' => self::countriesVisited($accountId),
            'species_seen' => SpeciesTrackingService::speciesStats($accountId)['total_seen'],
            'dives_per_year' => self::divesPerYear($accountId),
            'dives_per_site' => self::divesPerSite($accountId),
            'equipment_usage' => self::equipmentUsage($accountId),
            'average_dive_cost' => self::averageDiveCost($accountId),
            'sac_trend' => self::sacTrend($accountId),
            'certification_progress' => self::certificationProgress($accountId),
            'goal_progress' => self::goalProgress($accountId),
        ];
    }

    private static function totals(int $accountId, string $system): array
    {
        $pdo = Connection::pdo();

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS total_dives,
                    COALESCE(SUM(duration_minutes), 0) AS total_bottom_time_minutes,
                    MAX(max_depth_m) AS max_depth_m,
                    AVG(avg_depth_m) AS avg_depth_m
             FROM dives WHERE account_id = ?'
        );
        $stmt->execute([$accountId]);
        $row = $stmt->fetch();

        return [
            'total_dives' => (int) $row['total_dives'],
            'total_bottom_time_minutes' => (int) $row['total_bottom_time_minutes'],
            'max_depth_display' => Units::depthToDisplay($row['max_depth_m'] !== null ? (float) $row['max_depth_m'] : null, $system),
            'avg_depth_display' => Units::depthToDisplay($row['avg_depth_m'] !== null ? (float) $row['avg_depth_m'] : null, $system),
            'depth_label' => Units::depthLabel($system),
        ];
    }

    private static function longestDive(int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT id, dive_number, dive_date, duration_minutes FROM dives
             WHERE account_id = ? AND duration_minutes IS NOT NULL
             ORDER BY duration_minutes DESC LIMIT 1'
        );
        $stmt->execute([$accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    private static function deepestDive(int $accountId, string $system): ?array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT id, dive_number, dive_date, max_depth_m FROM dives
             WHERE account_id = ? AND max_depth_m IS NOT NULL
             ORDER BY max_depth_m DESC LIMIT 1'
        );
        $stmt->execute([$accountId]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        $row['max_depth_display'] = Units::depthToDisplay((float) $row['max_depth_m'], $system);
        $row['depth_label'] = Units::depthLabel($system);

        return $row;
    }

    private static function sitesVisited(int $accountId): int
    {
        $stmt = Connection::pdo()->prepare('SELECT COUNT(DISTINCT dive_site_id) FROM dives WHERE account_id = ? AND dive_site_id IS NOT NULL');
        $stmt->execute([$accountId]);

        return (int) $stmt->fetchColumn();
    }

    private static function countriesVisited(int $accountId): int
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT COUNT(DISTINCT ds.country) FROM dives d
             JOIN dive_sites ds ON ds.id = d.dive_site_id
             WHERE d.account_id = ? AND ds.country IS NOT NULL AND ds.country != ''"
        );
        $stmt->execute([$accountId]);

        return (int) $stmt->fetchColumn();
    }

    private static function divesPerYear(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT YEAR(dive_date) AS year, COUNT(*) AS dive_count FROM dives
             WHERE account_id = ? GROUP BY YEAR(dive_date) ORDER BY year DESC'
        );
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    private static function divesPerSite(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT COALESCE(ds.name, d.dive_site_name, 'Unknown') AS site_name, COUNT(*) AS dive_count
             FROM dives d LEFT JOIN dive_sites ds ON ds.id = d.dive_site_id
             WHERE d.account_id = ?
             GROUP BY COALESCE(ds.name, d.dive_site_name, 'Unknown')
             ORDER BY dive_count DESC LIMIT 10"
        );
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    /** Most-used gear (brief: "equipment usage") — reuses EquipmentService's own dive_count computation. */
    private static function equipmentUsage(int $accountId): array
    {
        $items = EquipmentService::listForAccount($accountId);
        usort($items, static fn ($a, $b) => (int) $b['dive_count'] <=> (int) $a['dive_count']);

        return array_slice(array_map(static fn ($item) => [
            'label' => trim(($item['manufacturer'] ?? '') . ' ' . ($item['model'] ?? '') . ' — ' . $item['equipment_type']),
            'dive_count' => (int) $item['dive_count'],
        ], $items), 0, 10);
    }

    /**
     * Average cost per dive, for dives that were part of a trip with logged
     * costs — dives outside a costed trip have no known cost, so they're
     * excluded rather than treated as free (honest, not fabricated).
     */
    private static function averageDiveCost(int $accountId): ?float
    {
        // Pre-aggregate cost and dive-count per trip *before* joining them —
        // joining trip_costs and dives directly on trip_id would fan out
        // into a cross product for any trip with more than one of each,
        // multiplying both the cost total and the dive count.
        $stmt = Connection::pdo()->prepare(
            'SELECT COALESCE(SUM(costs.total_cost), 0) AS total_cost, COALESCE(SUM(diveCounts.dive_count), 0) AS dive_count
             FROM trips t
             JOIN (SELECT trip_id, SUM(amount) AS total_cost FROM trip_costs WHERE account_id = ? GROUP BY trip_id) costs ON costs.trip_id = t.id
             LEFT JOIN (SELECT trip_id, COUNT(*) AS dive_count FROM dives WHERE account_id = ? AND trip_id IS NOT NULL GROUP BY trip_id) diveCounts ON diveCounts.trip_id = t.id
             WHERE t.account_id = ?'
        );
        $stmt->execute([$accountId, $accountId, $accountId]);
        $row = $stmt->fetch();

        $diveCount = (int) $row['dive_count'];

        return $diveCount > 0 ? round((float) $row['total_cost'] / $diveCount, 2) : null;
    }

    /** SAC/RMV over time (brief: "SAC/RMV trends") — reuses DiveService::calculateSac() per dive, chronological. */
    private static function sacTrend(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT id, dive_number, dive_date, cylinder_size, cylinder_unit, start_pressure_bar, end_pressure_bar, avg_depth_m, duration_minutes
             FROM dives WHERE account_id = ? ORDER BY dive_date ASC'
        );
        $stmt->execute([$accountId]);

        $trend = [];
        foreach ($stmt->fetchAll() as $dive) {
            $sac = DiveService::calculateSac($dive);
            if ($sac !== null) {
                $trend[] = ['dive_id' => $dive['id'], 'dive_number' => $dive['dive_number'], 'dive_date' => $dive['dive_date'], 'sac_lpm' => $sac];
            }
        }

        return $trend;
    }

    /** Counts by computed expiry status (brief: "certification progress") — reuses CertificationService::expiryStatusFor(). */
    private static function certificationProgress(int $accountId): array
    {
        $counts = ['Valid' => 0, 'Expiring soon' => 0, 'Expired' => 0, 'No expiry' => 0];
        foreach (CertificationService::listForAccount($accountId) as $cert) {
            $counts[CertificationService::expiryStatusFor($cert['expiry_date'])['label']]++;
        }

        return $counts;
    }

    /** Counts by computed achieved/active/abandoned (brief: "goal progress") — reuses GoalService's own progress computation. */
    private static function goalProgress(int $accountId): array
    {
        $counts = ['achieved' => 0, 'in_progress' => 0, 'abandoned' => 0];
        foreach (GoalService::listForAccount($accountId) as $goal) {
            if ($goal['achieved']) {
                $counts['achieved']++;
            } elseif ($goal['status'] === 'abandoned') {
                $counts['abandoned']++;
            } else {
                $counts['in_progress']++;
            }
        }

        return $counts;
    }
}
