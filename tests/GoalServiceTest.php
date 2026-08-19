<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Certifications\CertificationService;
use DivingOS\Modules\Goals\GoalService;
use PHPUnit\Framework\TestCase;

final class GoalServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $goalIds = [];
    private array $certIds = [];
    private array $diveIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'goaltest2+' . bin2hex(random_bytes(6)) . '@example.test';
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
            $pdo->prepare('DELETE FROM goals WHERE id = ?')->execute([$id]);
        }
        foreach ($this->certIds as $id) {
            $pdo->prepare('DELETE FROM certifications WHERE id = ?')->execute([$id]);
        }
        foreach ($this->diveIds as $id) {
            $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    private function addDive(string $date, string $type = 'Recreational'): int
    {
        $pdo = Connection::pdo();
        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_type, dive_site_name, created_at) VALUES (?, ?, ?, ?, 'Test Site', NOW())")
            ->execute([$this->accountId, $this->userId, $date, $type]);
        $id = (int) $pdo->lastInsertId();
        $this->diveIds[] = $id;

        return $id;
    }

    public function test_title_required(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        GoalService::create($this->accountId, $this->userId, ['title' => '', 'goal_type' => 'dive_count', 'target_count' => '10']);
    }

    public function test_dive_count_target_must_be_positive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        GoalService::create($this->accountId, $this->userId, ['title' => 'Dives', 'goal_type' => 'dive_count', 'target_count' => '0']);
    }

    public function test_dive_type_count_requires_a_type(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        GoalService::create($this->accountId, $this->userId, ['title' => 'Night dives', 'goal_type' => 'dive_type_count', 'target_count' => '5']);
    }

    public function test_dive_count_progress_is_computed_not_stored(): void
    {
        $goal = GoalService::create($this->accountId, $this->userId, ['title' => 'Do 2 dives', 'goal_type' => 'dive_count', 'target_count' => '2']);
        $this->goalIds[] = (int) $goal['id'];

        $this->assertSame(0, $goal['current_count']);
        $this->assertFalse($goal['achieved']);

        $this->addDive('2026-01-01');
        $reloaded = GoalService::find((int) $goal['id'], $this->accountId);
        $this->assertSame(1, $reloaded['current_count']);
        $this->assertFalse($reloaded['achieved']);

        $this->addDive('2026-01-05');
        $reloaded = GoalService::find((int) $goal['id'], $this->accountId);
        $this->assertSame(2, $reloaded['current_count']);
        $this->assertTrue($reloaded['achieved']);
        $this->assertSame('2026-01-05', $reloaded['completion_date']);
    }

    public function test_dive_type_count_only_counts_matching_type(): void
    {
        $goal = GoalService::create($this->accountId, $this->userId, [
            'title' => 'Night dives', 'goal_type' => 'dive_type_count', 'target_count' => '1', 'dive_type_filter' => 'Night',
        ]);
        $this->goalIds[] = (int) $goal['id'];

        $this->addDive('2026-01-01', 'Recreational');
        $reloaded = GoalService::find((int) $goal['id'], $this->accountId);
        $this->assertSame(0, $reloaded['current_count']);

        $this->addDive('2026-01-02', 'Night');
        $reloaded = GoalService::find((int) $goal['id'], $this->accountId);
        $this->assertSame(1, $reloaded['current_count']);
        $this->assertTrue($reloaded['achieved']);
    }

    public function test_certification_goal_achieved_when_cert_exists(): void
    {
        $cert = CertificationService::create($this->accountId, $this->userId, ['name' => 'Rescue Diver']);
        $this->certIds[] = (int) $cert['id'];

        $goal = GoalService::create($this->accountId, $this->userId, [
            'title' => 'Become Rescue certified', 'goal_type' => 'certification', 'related_certification_id' => (string) $cert['id'],
        ]);
        $this->goalIds[] = (int) $goal['id'];

        $this->assertTrue($goal['achieved']);
        $this->assertSame(1, $goal['current_count']);
    }

    public function test_custom_goal_only_achieved_after_manual_mark(): void
    {
        $goal = GoalService::create($this->accountId, $this->userId, ['title' => 'Master buoyancy', 'goal_type' => 'custom']);
        $this->goalIds[] = (int) $goal['id'];

        $this->assertFalse($goal['achieved']);

        GoalService::markCustomAchieved((int) $goal['id'], $this->accountId);
        $reloaded = GoalService::find((int) $goal['id'], $this->accountId);
        $this->assertTrue($reloaded['achieved']);
        $this->assertNotNull($reloaded['completion_date']);
    }

    public function test_abandon_reactivate_and_delete(): void
    {
        $goal = GoalService::create($this->accountId, $this->userId, ['title' => 'Abandon me', 'goal_type' => 'dive_count', 'target_count' => '10']);
        $id = (int) $goal['id'];
        $this->goalIds[] = $id;

        $this->assertTrue(GoalService::abandon($id, $this->accountId));
        $this->assertSame('abandoned', GoalService::find($id, $this->accountId)['status']);

        $this->assertTrue(GoalService::reactivate($id, $this->accountId));
        $this->assertSame('active', GoalService::find($id, $this->accountId)['status']);

        $this->assertTrue(GoalService::delete($id, $this->accountId));
        $this->assertNull(GoalService::find($id, $this->accountId));
        $this->goalIds = array_diff($this->goalIds, [$id]);
    }

    public function test_account_isolation(): void
    {
        $goal = GoalService::create($this->accountId, $this->userId, ['title' => 'Mine', 'goal_type' => 'dive_count', 'target_count' => '5']);
        $this->goalIds[] = (int) $goal['id'];

        $this->assertNull(GoalService::find((int) $goal['id'], 999999));
    }
}
