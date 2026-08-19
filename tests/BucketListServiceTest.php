<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\BucketList\BucketListService;
use PHPUnit\Framework\TestCase;

final class BucketListServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $itemIds = [];
    private array $diveIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'bucketlisttest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Bucket List Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->itemIds as $id) {
            $pdo->prepare('DELETE FROM bucket_list_items WHERE id = ?')->execute([$id]);
        }
        foreach ($this->diveIds as $id) {
            $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function test_create_requires_title(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        BucketListService::create($this->accountId, $this->userId, ['title' => '']);
    }

    public function test_create_defaults_status_and_priority(): void
    {
        $item = BucketListService::create($this->accountId, $this->userId, ['title' => 'Dive a wreck']);
        $this->itemIds[] = (int) $item['id'];

        $this->assertSame('not_started', $item['status']);
        $this->assertSame('Someday', $item['priority']);
    }

    public function test_mark_done_sets_achieved_at(): void
    {
        $item = BucketListService::create($this->accountId, $this->userId, ['title' => 'Try night diving']);
        $id = (int) $item['id'];
        $this->itemIds[] = $id;

        $this->assertTrue(BucketListService::markDone($id, $this->accountId, $this->userId));

        $reloaded = BucketListService::find($id, $this->accountId);
        $this->assertSame('done', $reloaded['status']);
        $this->assertNotNull($reloaded['achieved_at']);
    }

    public function test_mark_done_with_foreign_dive_id_is_ignored(): void
    {
        $item = BucketListService::create($this->accountId, $this->userId, ['title' => 'Try cave diving']);
        $id = (int) $item['id'];
        $this->itemIds[] = $id;

        BucketListService::markDone($id, $this->accountId, $this->userId, 999999);

        $reloaded = BucketListService::find($id, $this->accountId);
        $this->assertSame('done', $reloaded['status']);
        $this->assertNull($reloaded['linked_dive_id']);
    }

    public function test_mark_done_links_a_real_owned_dive(): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare("INSERT INTO dives (account_id, user_id, dive_date, dive_site_name, created_at) VALUES (?, ?, '2026-02-01', 'Wreck Site', NOW())")
            ->execute([$this->accountId, $this->userId]);
        $diveId = (int) $pdo->lastInsertId();
        $this->diveIds[] = $diveId;

        $item = BucketListService::create($this->accountId, $this->userId, ['title' => 'Dive the wreck']);
        $id = (int) $item['id'];
        $this->itemIds[] = $id;

        BucketListService::markDone($id, $this->accountId, $this->userId, $diveId);

        $reloaded = BucketListService::find($id, $this->accountId);
        $this->assertSame($diveId, (int) $reloaded['linked_dive_id']);
    }

    public function test_reopen_clears_completion_fields(): void
    {
        $item = BucketListService::create($this->accountId, $this->userId, ['title' => 'Reopen me']);
        $id = (int) $item['id'];
        $this->itemIds[] = $id;

        BucketListService::markDone($id, $this->accountId, $this->userId);
        BucketListService::reopen($id, $this->accountId);

        $reloaded = BucketListService::find($id, $this->accountId);
        $this->assertSame('not_started', $reloaded['status']);
        $this->assertNull($reloaded['achieved_at']);
    }

    public function test_account_isolation(): void
    {
        $item = BucketListService::create($this->accountId, $this->userId, ['title' => 'Mine only']);
        $this->itemIds[] = (int) $item['id'];

        $this->assertNull(BucketListService::find((int) $item['id'], 999999));
    }

    public function test_delete(): void
    {
        $item = BucketListService::create($this->accountId, $this->userId, ['title' => 'Delete me']);
        $id = (int) $item['id'];
        $this->itemIds[] = $id;

        $this->assertTrue(BucketListService::delete($id, $this->accountId, $this->userId));
        $this->assertNull(BucketListService::find($id, $this->accountId));
        $this->itemIds = array_diff($this->itemIds, [$id]);
    }
}
