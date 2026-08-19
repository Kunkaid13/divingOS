<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Certifications\CertificationService;
use DivingOS\Modules\Goals\GoalService;
use DivingOS\Modules\Species\SpeciesEncounterService;
use DivingOS\Modules\Species\SpeciesService;
use DivingOS\Modules\Statistics\StatisticsService;
use PHPUnit\Framework\TestCase;

final class StatisticsServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $diveIds = [];
    private array $siteIds = [];
    private array $tripIds = [];
    private array $certIds = [];
    private array $goalIds = [];
    private array $speciesIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'statstest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Stats Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->diveIds as $id) {
            $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$id]);
        }
        foreach ($this->tripIds as $id) {
            $pdo->prepare('DELETE FROM trips WHERE id = ?')->execute([$id]);
        }
        foreach ($this->siteIds as $id) {
            $pdo->prepare('DELETE FROM dive_sites WHERE id = ?')->execute([$id]);
        }
        foreach ($this->certIds as $id) {
            $pdo->prepare('DELETE FROM certifications WHERE id = ?')->execute([$id]);
        }
        foreach ($this->goalIds as $id) {
            $pdo->prepare('DELETE FROM goals WHERE id = ?')->execute([$id]);
        }
        foreach ($this->speciesIds as $id) {
            $pdo->prepare('DELETE FROM species WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    private function addSite(string $name, string $country): int
    {
        $pdo = Connection::pdo();
        $pdo->prepare('INSERT INTO dive_sites (account_id, name, country, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$this->accountId, $name, $country]);
        $id = (int) $pdo->lastInsertId();
        $this->siteIds[] = $id;

        return $id;
    }

    private function addDive(array $fields): int
    {
        $fields = array_merge(['dive_site_name' => 'Stats Test Site'], $fields);

        $pdo = Connection::pdo();
        $columns = array_merge(['account_id', 'user_id', 'created_at'], array_keys($fields));
        $placeholders = array_merge(['?', '?', 'NOW()'], array_fill(0, count($fields), '?'));
        $sql = 'INSERT INTO dives (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')';
        $pdo->prepare($sql)->execute(array_merge([$this->accountId, $this->userId], array_values($fields)));
        $id = (int) $pdo->lastInsertId();
        $this->diveIds[] = $id;

        return $id;
    }

    public function test_overview_computes_totals_from_real_dives(): void
    {
        $site = $this->addSite('Test Reef', 'Egypt');
        $this->addDive(['dive_date' => '2025-06-01', 'duration_minutes' => 40, 'max_depth_m' => 18.0, 'avg_depth_m' => 12.0, 'dive_site_id' => $site]);
        $this->addDive(['dive_date' => '2026-06-01', 'duration_minutes' => 55, 'max_depth_m' => 30.0, 'avg_depth_m' => 15.0, 'dive_site_id' => $site]);

        $stats = StatisticsService::overview($this->accountId, 'metric');

        $this->assertSame(2, $stats['totals']['total_dives']);
        $this->assertSame(95, $stats['totals']['total_bottom_time_minutes']);
        $this->assertSame(30.0, $stats['totals']['max_depth_display']);
        $this->assertSame(1, $stats['sites_visited']);
        $this->assertSame(1, $stats['countries_visited']);

        $this->assertSame(55, $stats['longest_dive']['duration_minutes']);
        $this->assertSame(30.0, (float) $stats['deepest_dive']['max_depth_m']);

        $byYear = array_column($stats['dives_per_year'], 'dive_count', 'year');
        $this->assertSame(1, $byYear['2025']);
        $this->assertSame(1, $byYear['2026']);
    }

    public function test_sac_trend_only_includes_dives_with_complete_metric_data(): void
    {
        // Complete metric data — should be included.
        $this->addDive([
            'dive_date' => '2026-01-01', 'cylinder_size' => 12.0, 'cylinder_unit' => 'liters',
            'start_pressure_bar' => 200.0, 'end_pressure_bar' => 80.0, 'avg_depth_m' => 15.0, 'duration_minutes' => 45,
        ]);
        // Missing pressure data — should be excluded, not error.
        $this->addDive(['dive_date' => '2026-01-05', 'duration_minutes' => 30]);

        $stats = StatisticsService::overview($this->accountId, 'metric');

        $this->assertCount(1, $stats['sac_trend']);
        $this->assertGreaterThan(0, $stats['sac_trend'][0]['sac_lpm']);
    }

    public function test_average_dive_cost_only_counts_dives_on_costed_trips(): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare("INSERT INTO trips (account_id, name, status, created_at) VALUES (?, 'Costed Trip', 'Completed', NOW())")
            ->execute([$this->accountId]);
        $tripId = (int) $pdo->lastInsertId();
        $this->tripIds[] = $tripId;

        $pdo->prepare('INSERT INTO trip_costs (trip_id, account_id, category, amount, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$tripId, $this->accountId, 'Dive Operator', 300.00]);

        $this->addDive(['dive_date' => '2026-02-01', 'trip_id' => $tripId]);
        $this->addDive(['dive_date' => '2026-02-02', 'trip_id' => $tripId]);
        // A dive with no trip at all shouldn't dilute or inflate the average.
        $this->addDive(['dive_date' => '2026-02-03']);

        $stats = StatisticsService::overview($this->accountId, 'metric');

        $this->assertSame(150.0, $stats['average_dive_cost']); // 300 / 2 costed dives, not 3
    }

    public function test_certification_and_goal_progress_reuse_their_own_modules_computation(): void
    {
        $valid = CertificationService::create($this->accountId, $this->userId, [
            'name' => 'Valid Cert', 'expiry_date' => (new \DateTimeImmutable('+2 years'))->format('Y-m-d'),
        ]);
        $this->certIds[] = (int) $valid['id'];
        $expired = CertificationService::create($this->accountId, $this->userId, [
            'name' => 'Expired Cert', 'expiry_date' => (new \DateTimeImmutable('-1 day'))->format('Y-m-d'),
        ]);
        $this->certIds[] = (int) $expired['id'];

        $achieved = GoalService::create($this->accountId, $this->userId, ['title' => 'Custom done', 'goal_type' => 'custom']);
        $this->goalIds[] = (int) $achieved['id'];
        GoalService::markCustomAchieved((int) $achieved['id'], $this->accountId);

        $inProgress = GoalService::create($this->accountId, $this->userId, ['title' => 'Custom pending', 'goal_type' => 'custom']);
        $this->goalIds[] = (int) $inProgress['id'];

        $stats = StatisticsService::overview($this->accountId, 'metric');

        $this->assertSame(1, $stats['certification_progress']['Valid']);
        $this->assertSame(1, $stats['certification_progress']['Expired']);
        $this->assertSame(1, $stats['goal_progress']['achieved']);
        $this->assertSame(1, $stats['goal_progress']['in_progress']);
    }

    public function test_species_seen_reuses_species_tracking_stats(): void
    {
        $species = SpeciesService::create($this->accountId, $this->userId, ['common_name' => 'Stats Test Fish']);
        $this->speciesIds[] = (int) $species['id'];
        SpeciesEncounterService::add((int) $species['id'], $this->accountId, ['encounter_date' => '2026-01-01']);

        $stats = StatisticsService::overview($this->accountId, 'metric');

        $this->assertGreaterThanOrEqual(1, $stats['species_seen']);
    }

    public function test_empty_account_returns_sane_defaults_not_errors(): void
    {
        $stats = StatisticsService::overview($this->accountId, 'metric');

        $this->assertSame(0, $stats['totals']['total_dives']);
        $this->assertNull($stats['longest_dive']);
        $this->assertNull($stats['deepest_dive']);
        $this->assertNull($stats['average_dive_cost']);
        $this->assertSame([], $stats['sac_trend']);
    }
}
