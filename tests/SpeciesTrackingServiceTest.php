<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Species\SpeciesEncounterService;
use DivingOS\Modules\Species\SpeciesService;
use DivingOS\Modules\Species\SpeciesTrackingService;
use PHPUnit\Framework\TestCase;

final class SpeciesTrackingServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $speciesIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'trackingtest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Tracking Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->speciesIds as $id) {
            $pdo->prepare('DELETE FROM species WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function test_status_tiers_by_encounter_count(): void
    {
        $this->assertSame('Not Seen', SpeciesTrackingService::statusFor(0, false)['label']);
        $this->assertSame('Wanted', SpeciesTrackingService::statusFor(0, true)['label']);
        $this->assertSame('Seen', SpeciesTrackingService::statusFor(1, false)['label']);
        $this->assertSame('Seen', SpeciesTrackingService::statusFor(4, false)['label']);
        $this->assertSame('Frequently Seen', SpeciesTrackingService::statusFor(5, false)['label']);
        $this->assertSame('Frequently Seen', SpeciesTrackingService::statusFor(20, false)['label']);
    }

    public function test_wanted_and_seen_cannot_coexist_because_seen_wins(): void
    {
        // A species with 1+ encounters is never shown as "Wanted", even if
        // is_wanted is still true in storage — structurally can't drift.
        $status = SpeciesTrackingService::statusFor(1, true);
        $this->assertSame('Seen', $status['label']);
    }

    public function test_toggle_wanted_creates_row_lazily_and_flips(): void
    {
        $species = SpeciesService::create($this->accountId, $this->userId, ['common_name' => 'Wantable Fish']);
        $id = (int) $species['id'];
        $this->speciesIds[] = $id;

        $this->assertNull(SpeciesTrackingService::getTracking($id, $this->accountId));

        $now = SpeciesTrackingService::toggleWanted($id, $this->accountId);
        $this->assertTrue($now);

        $again = SpeciesTrackingService::toggleWanted($id, $this->accountId);
        $this->assertFalse($again);
    }

    public function test_toggle_wanted_rejects_species_not_visible_to_account(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SpeciesTrackingService::toggleWanted(999999, $this->accountId);
    }

    public function test_notes_are_stored_per_account(): void
    {
        $species = SpeciesService::create($this->accountId, $this->userId, ['common_name' => 'Noted Fish']);
        $id = (int) $species['id'];
        $this->speciesIds[] = $id;

        SpeciesTrackingService::updateNotes($id, $this->accountId, 'Always hides under ledges');

        $tracking = SpeciesTrackingService::getTracking($id, $this->accountId);
        $this->assertSame('Always hides under ledges', $tracking['notes']);
    }

    public function test_species_stats_reflect_real_encounters(): void
    {
        $species = SpeciesService::create($this->accountId, $this->userId, ['common_name' => 'Statted Fish', 'category' => 'Fish']);
        $id = (int) $species['id'];
        $this->speciesIds[] = $id;

        SpeciesEncounterService::add($id, $this->accountId, ['encounter_date' => date('Y-01-15')]);

        $stats = SpeciesTrackingService::speciesStats($this->accountId);
        $this->assertGreaterThanOrEqual(1, $stats['total_seen']);
        $this->assertGreaterThanOrEqual(1, $stats['new_this_year']);

        $rareIds = array_column($stats['rare'], 'id');
        $this->assertContains($id, $rareIds); // exactly 1 encounter = personally rare
    }
}
