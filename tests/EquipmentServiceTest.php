<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Equipment\EquipmentService;
use PHPUnit\Framework\TestCase;

final class EquipmentServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $equipmentIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'equiptest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Equipment Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->equipmentIds as $id) {
            $pdo->prepare('DELETE FROM equipment WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function test_create_requires_equipment_type(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        EquipmentService::create($this->accountId, $this->userId, ['equipment_type' => '']);
    }

    public function test_create_and_find_round_trip(): void
    {
        $item = EquipmentService::create($this->accountId, $this->userId, ['equipment_type' => 'Fins', 'manufacturer' => 'Mares']);
        $this->equipmentIds[] = (int) $item['id'];

        $found = EquipmentService::find((int) $item['id'], $this->accountId);
        $this->assertNotNull($found);
        $this->assertSame('Mares', $found['manufacturer']);
        $this->assertSame(0, (int) $found['dive_count']);
        $this->assertNull($found['latest_next_due_date']);
    }

    public function test_defaults_to_active_status(): void
    {
        $item = EquipmentService::create($this->accountId, $this->userId, ['equipment_type' => 'Fins']);
        $this->equipmentIds[] = (int) $item['id'];

        $this->assertSame('Active', $item['status']);
    }

    public function test_account_isolation(): void
    {
        $item = EquipmentService::create($this->accountId, $this->userId, ['equipment_type' => 'Fins']);
        $this->equipmentIds[] = (int) $item['id'];

        $this->assertNull(EquipmentService::find((int) $item['id'], 999999));
    }

    public function test_sync_dive_equipment_only_links_own_account_items(): void
    {
        $pdo = Connection::pdo();
        $item = EquipmentService::create($this->accountId, $this->userId, ['equipment_type' => 'Fins']);
        $this->equipmentIds[] = (int) $item['id'];

        // dive_equipment.dive_id has a real FK, so this needs an actual dive row.
        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, created_at) VALUES (?, ?, '2026-01-01', 'Test Site', NOW())")
            ->execute([$this->accountId, $this->userId]);
        $diveId = (int) $pdo->lastInsertId();

        // A foreign id (belongs to no account here) should be silently dropped, not linked.
        EquipmentService::syncDiveEquipment($diveId, [(int) $item['id'], 888888], $this->accountId);

        $linked = EquipmentService::equipmentIdsForDive($diveId);
        $this->assertSame([(int) $item['id']], $linked);

        $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$diveId]);
    }
}
