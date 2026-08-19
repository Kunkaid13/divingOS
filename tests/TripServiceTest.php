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
        $this->assertNull($summary['species_encountered']);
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
}
