<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Species\SpeciesService;
use PHPUnit\Framework\TestCase;

final class SpeciesServiceTest extends TestCase
{
    private ?int $accountA = null;
    private ?int $accountB = null;
    private ?int $userA = null;
    private array $speciesIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        [$this->userA, $this->accountA] = $this->makeAccount($pdo);
        [, $this->accountB] = $this->makeAccount($pdo);
    }

    private function makeAccount(\PDO $pdo): array
    {
        $email = 'speciestest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Species Tester']);
        $userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$userId]);

        return [$userId, (int) $pdo->lastInsertId()];
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->speciesIds as $id) {
            $pdo->prepare('DELETE FROM species WHERE id = ?')->execute([$id]);
        }
        foreach ([$this->accountA, $this->accountB] as $accountId) {
            $userId = $pdo->query("SELECT owner_user_id FROM accounts WHERE id = {$accountId}")->fetchColumn();
            $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$accountId]);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
        }
    }

    public function test_official_catalogue_entries_are_visible_to_every_account(): void
    {
        $whaleShark = $this->fetchOfficial('Whale Shark');
        $this->assertNotNull(SpeciesService::find((int) $whaleShark['id'], $this->accountA));
        $this->assertNotNull(SpeciesService::find((int) $whaleShark['id'], $this->accountB));
    }

    public function test_official_entries_are_not_editable_by_regular_accounts(): void
    {
        $whaleShark = $this->fetchOfficial('Whale Shark');
        $result = SpeciesService::update((int) $whaleShark['id'], $this->accountA, $this->userA, ['common_name' => 'Hacked']);
        $this->assertNull($result);

        $unchanged = SpeciesService::find((int) $whaleShark['id'], $this->accountA);
        $this->assertSame('Whale Shark', $unchanged['common_name']);
    }

    public function test_private_entry_is_invisible_to_other_accounts(): void
    {
        $species = SpeciesService::create($this->accountA, $this->userA, ['common_name' => 'My Secret Fish']);
        $this->speciesIds[] = (int) $species['id'];

        $this->assertNotNull(SpeciesService::find((int) $species['id'], $this->accountA));
        $this->assertNull(SpeciesService::find((int) $species['id'], $this->accountB));
    }

    public function test_private_entry_does_not_appear_in_other_accounts_catalogue_browse(): void
    {
        $species = SpeciesService::create($this->accountA, $this->userA, ['common_name' => 'Only Mine']);
        $this->speciesIds[] = (int) $species['id'];

        $browseB = SpeciesService::browseForAccount($this->accountB);
        $ids = array_column($browseB, 'id');
        $this->assertNotContains((int) $species['id'], $ids);
    }

    public function test_new_user_created_entry_defaults_to_pending_review(): void
    {
        $species = SpeciesService::create($this->accountA, $this->userA, ['common_name' => 'Needs Review']);
        $this->speciesIds[] = (int) $species['id'];

        $this->assertSame('pending', $species['review_status']);
    }

    public function test_promote_makes_entry_globally_visible_and_preserves_provenance(): void
    {
        $species = SpeciesService::create($this->accountA, $this->userA, ['common_name' => 'Promotable Fish']);
        $id = (int) $species['id'];
        $this->speciesIds[] = $id;

        $promoted = SpeciesService::promote($id, $this->userA);

        $this->assertNull($promoted['account_id']);
        $this->assertSame('approved', $promoted['review_status']);
        $this->assertSame($this->accountA, (int) $promoted['promoted_from_account_id']);
        $this->assertSame($this->userA, (int) $promoted['created_by_user_id']);

        // Now visible to a totally different account.
        $this->assertNotNull(SpeciesService::find($id, $this->accountB));
    }

    public function test_reject_keeps_entry_private_but_marks_review_status(): void
    {
        $species = SpeciesService::create($this->accountA, $this->userA, ['common_name' => 'Rejected Fish']);
        $id = (int) $species['id'];
        $this->speciesIds[] = $id;

        SpeciesService::reject($id, $this->userA);

        $reloaded = SpeciesService::find($id, $this->accountA);
        $this->assertSame('rejected', $reloaded['review_status']);
        $this->assertNull(SpeciesService::find($id, $this->accountB)); // still private
    }

    public function test_common_name_required(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SpeciesService::create($this->accountA, $this->userA, ['common_name' => '']);
    }

    public function test_min_depth_cannot_exceed_max_depth(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SpeciesService::create($this->accountA, $this->userA, [
            'common_name' => 'Bad Depths', 'depth_range_min_m' => '50', 'depth_range_max_m' => '10',
        ]);
    }

    public function test_find_and_browse_agree_on_encounter_stats(): void
    {
        $species = SpeciesService::create($this->accountA, $this->userA, ['common_name' => 'Consistency Fish']);
        $id = (int) $species['id'];
        $this->speciesIds[] = $id;

        \DivingOS\Modules\Species\SpeciesEncounterService::add($id, $this->accountA, ['encounter_date' => '2026-01-01']);

        $found = SpeciesService::find($id, $this->accountA);
        $browsed = array_values(array_filter(SpeciesService::browseForAccount($this->accountA), static fn ($s) => (int) $s['id'] === $id))[0];

        $this->assertSame($found['encounter_count'], $browsed['encounter_count']);
        $this->assertSame($found['first_sighting'], $browsed['first_sighting']);
        $this->assertSame(1, (int) $found['encounter_count']);
    }

    private function fetchOfficial(string $commonName): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM species WHERE common_name = ? AND account_id IS NULL');
        $stmt->execute([$commonName]);
        $row = $stmt->fetch();
        $this->assertNotFalse($row, "Seeded official species '{$commonName}' not found — run the OfficialSpeciesSeeder.");

        return $row;
    }
}
