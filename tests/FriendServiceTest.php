<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Social\FriendService;
use PHPUnit\Framework\TestCase;

final class FriendServiceTest extends TestCase
{
    private array $userIds = [];
    private array $accountIds = [];

    private function makeUser(string $label): int
    {
        $pdo = Connection::pdo();
        $email = 'friendtest+' . $label . '+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Friend Tester ' . $label]);
        $id = (int) $pdo->lastInsertId();
        $this->userIds[] = $id;

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$id]);
        $this->accountIds[] = (int) $pdo->lastInsertId();

        return $id;
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->userIds as $id) {
            $pdo->prepare('DELETE FROM friendships WHERE requester_user_id = ? OR addressee_user_id = ?')->execute([$id, $id]);
        }
        foreach ($this->accountIds as $id) {
            $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$id]);
        }
        foreach ($this->userIds as $id) {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        }
    }

    public function test_send_request_starts_pending(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('b');

        FriendService::sendRequest($a, $b);

        $this->assertSame('pending_sent', FriendService::relationshipState($a, $b));
        $this->assertSame('pending_received', FriendService::relationshipState($b, $a));
        $this->assertFalse(FriendService::areFriends($a, $b));
    }

    public function test_accept_makes_them_friends_both_directions(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('b');

        $req = FriendService::sendRequest($a, $b);
        FriendService::respond((int) $req['id'], $b, 'accept');

        $this->assertTrue(FriendService::areFriends($a, $b));
        $this->assertTrue(FriendService::areFriends($b, $a));
        $this->assertSame('friends', FriendService::relationshipState($a, $b));
        $this->assertSame('friends', FriendService::relationshipState($b, $a));
    }

    public function test_decline_leaves_them_not_friends(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('b');

        $req = FriendService::sendRequest($a, $b);
        FriendService::respond((int) $req['id'], $b, 'decline');

        $this->assertFalse(FriendService::areFriends($a, $b));
        $this->assertSame('declined', FriendService::relationshipState($a, $b));
    }

    public function test_only_addressee_can_respond(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('b');

        $req = FriendService::sendRequest($a, $b);
        // The requester trying to accept their own outgoing request must be rejected.
        $result = FriendService::respond((int) $req['id'], $a, 'accept');

        $this->assertNull($result);
        $this->assertFalse(FriendService::areFriends($a, $b));
    }

    public function test_mutual_requests_auto_accept(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('b');

        FriendService::sendRequest($a, $b);
        // B independently requests A back before responding — mutual interest.
        FriendService::sendRequest($b, $a);

        $this->assertTrue(FriendService::areFriends($a, $b));
    }

    public function test_duplicate_request_is_not_created(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('b');

        $first = FriendService::sendRequest($a, $b);
        $second = FriendService::sendRequest($a, $b);

        $this->assertSame($first['id'], $second['id']);

        $count = Connection::pdo()->prepare('SELECT COUNT(*) FROM friendships WHERE requester_user_id = ? AND addressee_user_id = ?');
        $count->execute([$a, $b]);
        $this->assertSame(1, (int) $count->fetchColumn());
    }

    public function test_cannot_friend_self(): void
    {
        $a = $this->makeUser('a');

        $this->expectException(\InvalidArgumentException::class);
        FriendService::sendRequest($a, $a);
    }

    public function test_remove_deletes_accepted_friendship(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('b');

        $req = FriendService::sendRequest($a, $b);
        FriendService::respond((int) $req['id'], $b, 'accept');
        $this->assertTrue(FriendService::remove($a, $b));

        $this->assertFalse(FriendService::areFriends($a, $b));
        $this->assertSame('none', FriendService::relationshipState($a, $b));
    }

    public function test_remove_is_noop_when_not_friends(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('b');

        $this->assertFalse(FriendService::remove($a, $b));
    }

    public function test_search_finds_by_partial_name_and_email(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('SearchableUnique');

        $byName = FriendService::search('SearchableUnique', $a);
        $this->assertNotEmpty($byName);
        $this->assertSame($b, (int) $byName[0]['id']);

        $byEmail = FriendService::search('friendtest+searchableunique', $a);
        $this->assertNotEmpty($byEmail);
    }

    public function test_search_excludes_self_and_short_queries(): void
    {
        $a = $this->makeUser('a');

        $this->assertSame([], FriendService::search('a', $a));

        $results = FriendService::search('Friend Tester', $a);
        foreach ($results as $r) {
            $this->assertNotSame($a, (int) $r['id']);
        }
    }

    public function test_search_annotates_relationship_state(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('RelStateUnique');

        FriendService::sendRequest($a, $b);

        $results = FriendService::search('RelStateUnique', $a);
        $this->assertSame('pending_sent', $results[0]['relationship']);
    }

    public function test_list_friends_and_pending_lists(): void
    {
        $a = $this->makeUser('a');
        $b = $this->makeUser('b');
        $c = $this->makeUser('c');

        $req1 = FriendService::sendRequest($a, $b);
        FriendService::respond((int) $req1['id'], $b, 'accept');
        FriendService::sendRequest($c, $a);

        $friendsOfA = FriendService::listFriends($a);
        $this->assertCount(1, $friendsOfA);
        $this->assertSame($b, (int) $friendsOfA[0]['id']);

        $incomingA = FriendService::pendingIncoming($a);
        $this->assertCount(1, $incomingA);
        $this->assertSame($c, (int) $incomingA[0]['user_id']);

        $outgoingA = FriendService::pendingOutgoing($a);
        $this->assertSame([], $outgoingA);
    }
}
