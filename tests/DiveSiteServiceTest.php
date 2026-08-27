<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveSites\DiveSiteService;
use PHPUnit\Framework\TestCase;

/**
 * Integration test against the real dev database, same pattern as
 * AuthServiceTest — creates a throwaway account/user, cleans up after.
 */
final class DiveSiteServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $siteIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'sitetest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Site Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->siteIds as $id) {
            $pdo->prepare('DELETE FROM dive_sites WHERE id = ?')->execute([$id]);
        }
        if ($this->accountId !== null) {
            $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        }
        if ($this->userId !== null) {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
        }
    }

    public function test_create_requires_a_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DiveSiteService::create($this->accountId, $this->userId, ['name' => ''], 'metric');
    }

    public function test_create_and_find_round_trip(): void
    {
        $site = DiveSiteService::create($this->accountId, $this->userId, ['name' => 'Test Reef', 'latitude' => '1.5', 'longitude' => '2.5'], 'metric');
        $this->siteIds[] = (int) $site['id'];

        $found = DiveSiteService::find((int) $site['id'], $this->accountId);
        $this->assertNotNull($found);
        $this->assertSame('Test Reef', $found['name']);
    }

    public function test_favourite_toggle(): void
    {
        $site = DiveSiteService::create($this->accountId, $this->userId, ['name' => 'Fav Reef'], 'metric');
        $this->siteIds[] = (int) $site['id'];
        $this->assertFalse((bool) $site['is_favourite']);

        $toggled = DiveSiteService::toggleFavourite((int) $site['id'], $this->accountId, $this->userId);
        $this->assertTrue((bool) $toggled['is_favourite']);

        $toggledBack = DiveSiteService::toggleFavourite((int) $site['id'], $this->accountId, $this->userId);
        $this->assertFalse((bool) $toggledBack['is_favourite']);
    }

    public function test_account_isolation(): void
    {
        $site = DiveSiteService::create($this->accountId, $this->userId, ['name' => 'Private Reef'], 'metric');
        $this->siteIds[] = (int) $site['id'];

        $this->assertNull(DiveSiteService::find((int) $site['id'], 999999));
    }

    public function test_invalid_latitude_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DiveSiteService::create($this->accountId, $this->userId, ['name' => 'Bad Coords', 'latitude' => '999'], 'metric');
    }

    public function test_water_body_type_round_trips(): void
    {
        $site = DiveSiteService::create($this->accountId, $this->userId, ['name' => 'Inland Quarry', 'water_body_type' => 'Landlocked'], 'metric');
        $this->siteIds[] = (int) $site['id'];

        $this->assertSame('Landlocked', $site['water_body_type']);

        $found = DiveSiteService::find((int) $site['id'], $this->accountId);
        $this->assertSame('Landlocked', $found['water_body_type']);
    }

    public function test_water_body_type_rejects_values_outside_the_suggested_list(): void
    {
        $site = DiveSiteService::create($this->accountId, $this->userId, ['name' => 'Junk Value Site', 'water_body_type' => 'Not A Real Type'], 'metric');
        $this->siteIds[] = (int) $site['id'];

        $this->assertNull($site['water_body_type']);
    }
}
