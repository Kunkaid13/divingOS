<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Species\SpeciesEncounterService;
use DivingOS\Modules\Species\SpeciesGoalService;
use DivingOS\Modules\Species\SpeciesService;
use PHPUnit\Framework\TestCase;

final class SpeciesGoalServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $speciesIds = [];
    private array $goalIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'goaltest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Goal Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->goalIds as $id) {
            $pdo->prepare('DELETE FROM species_goals WHERE id = ?')->execute([$id]);
        }
        foreach ($this->speciesIds as $id) {
            $pdo->prepare('DELETE FROM species WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function test_title_required(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SpeciesGoalService::create($this->accountId, ['title' => '', 'target_count' => '10']);
    }

    public function test_target_count_must_be_positive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SpeciesGoalService::create($this->accountId, ['title' => 'See fish', 'target_count' => '0']);
    }

    public function test_progress_computed_not_stored(): void
    {
        $species = SpeciesService::create($this->accountId, $this->userId, ['common_name' => 'Goal Fish']);
        $speciesId = (int) $species['id'];
        $this->speciesIds[] = $speciesId;

        $goal = SpeciesGoalService::create($this->accountId, ['title' => 'See 1 species', 'target_count' => '1']);
        $this->goalIds[] = (int) $goal['id'];

        $this->assertSame(0, $goal['current_count']);
        $this->assertFalse($goal['achieved']);

        SpeciesEncounterService::add($speciesId, $this->accountId, ['encounter_date' => '2026-01-01']);

        $reloaded = SpeciesGoalService::find((int) $goal['id'], $this->accountId);
        $this->assertSame(1, $reloaded['current_count']);
        $this->assertTrue($reloaded['achieved']);
        $this->assertSame(100.0, $reloaded['percent']);
    }

    public function test_category_filtered_goal_only_counts_that_category(): void
    {
        $fish = SpeciesService::create($this->accountId, $this->userId, ['common_name' => 'Filtered Fish', 'category' => 'Fish']);
        $shark = SpeciesService::create($this->accountId, $this->userId, ['common_name' => 'Filtered Shark', 'category' => 'Shark']);
        $this->speciesIds[] = (int) $fish['id'];
        $this->speciesIds[] = (int) $shark['id'];

        SpeciesEncounterService::add((int) $fish['id'], $this->accountId, ['encounter_date' => '2026-01-01']);
        SpeciesEncounterService::add((int) $shark['id'], $this->accountId, ['encounter_date' => '2026-01-01']);

        $goal = SpeciesGoalService::create($this->accountId, ['title' => 'See 5 fish', 'target_count' => '5', 'category_filter' => 'Fish']);
        $this->goalIds[] = (int) $goal['id'];

        $reloaded = SpeciesGoalService::find((int) $goal['id'], $this->accountId);
        $this->assertSame(1, $reloaded['current_count']); // only the Fish-category one counts
    }

    public function test_abandon_and_delete(): void
    {
        $goal = SpeciesGoalService::create($this->accountId, ['title' => 'Abandon me', 'target_count' => '10']);
        $id = (int) $goal['id'];
        $this->goalIds[] = $id;

        $this->assertTrue(SpeciesGoalService::abandon($id, $this->accountId));
        $reloaded = SpeciesGoalService::find($id, $this->accountId);
        $this->assertSame('abandoned', $reloaded['status']);

        $this->assertTrue(SpeciesGoalService::delete($id, $this->accountId));
        $this->assertNull(SpeciesGoalService::find($id, $this->accountId));
        $this->goalIds = array_diff($this->goalIds, [$id]);
    }
}
