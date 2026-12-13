<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\Social\FeedService;
use DivingOS\Modules\Social\FriendService;
use DivingOS\Modules\Trips\TripService;
use PHPUnit\Framework\TestCase;

final class FeedServiceTest extends TestCase
{
    private array $userIds = [];
    private array $accountIds = [];
    private array $postIds = [];
    private array $diveIds = [];
    private array $tripIds = [];

    private function makeUser(string $label): array
    {
        $pdo = Connection::pdo();
        $email = 'feedtest+' . $label . '+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Feed Tester ' . $label]);
        $userId = (int) $pdo->lastInsertId();
        $this->userIds[] = $userId;

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$userId]);
        $accountId = (int) $pdo->lastInsertId();
        $this->accountIds[] = $accountId;

        return [$userId, $accountId];
    }

    private function friend(int $a, int $b): void
    {
        $req = FriendService::sendRequest($a, $b);
        FriendService::respond((int) $req['id'], $b, 'accept');
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->postIds as $id) {
            $pdo->prepare('DELETE FROM feed_posts WHERE id = ?')->execute([$id]);
        }
        foreach ($this->diveIds as $id) {
            $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$id]);
        }
        foreach ($this->tripIds as $id) {
            $pdo->prepare('DELETE FROM trips WHERE id = ?')->execute([$id]);
        }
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

    public function test_post_requires_non_empty_body(): void
    {
        [$a, $accA] = $this->makeUser('a');

        $this->expectException(\InvalidArgumentException::class);
        FeedService::post($a, $accA, '   ');
    }

    public function test_public_post_defaults_and_is_visible_to_anyone(): void
    {
        [$a, $accA] = $this->makeUser('a');
        [$b] = $this->makeUser('b');

        $post = FeedService::post($a, $accA, 'Hello divingOS');
        $this->postIds[] = (int) $post['id'];

        $this->assertSame('public', $post['visibility']);
        $this->assertNotNull(FeedService::find((int) $post['id'], $b));
    }

    public function test_global_timeline_shows_public_posts_from_non_friends(): void
    {
        [$a, $accA] = $this->makeUser('a');
        [$b] = $this->makeUser('b');
        [$c] = $this->makeUser('c');
        // a, b, c are not friends with each other at all.

        $post = FeedService::post($a, $accA, 'A public post visible to everyone');
        $this->postIds[] = (int) $post['id'];

        $timelineB = FeedService::timelineFor($b);
        $timelineC = FeedService::timelineFor($c);

        $this->assertContains((int) $post['id'], array_column($timelineB, 'id'));
        $this->assertContains((int) $post['id'], array_column($timelineC, 'id'));
    }

    public function test_friends_only_post_hidden_from_non_friends_visible_to_friends(): void
    {
        [$a, $accA] = $this->makeUser('a');
        [$b] = $this->makeUser('b');
        [$c] = $this->makeUser('c');

        $post = FeedService::post($a, $accA, 'Just for friends', 'friends');
        $this->postIds[] = (int) $post['id'];

        // C is not friends with A: should not see it either via find() or the timeline.
        $this->assertNull(FeedService::find((int) $post['id'], $c));
        $this->assertNotContains((int) $post['id'], array_column(FeedService::timelineFor($c), 'id'));

        // Now friend B with A.
        $this->friend($a, $b);

        $this->assertNotNull(FeedService::find((int) $post['id'], $b));
        $this->assertContains((int) $post['id'], array_column(FeedService::timelineFor($b), 'id'));
    }

    public function test_author_always_sees_own_friends_only_post(): void
    {
        [$a, $accA] = $this->makeUser('a');

        $post = FeedService::post($a, $accA, 'My own private-ish post', 'friends');
        $this->postIds[] = (int) $post['id'];

        $this->assertNotNull(FeedService::find((int) $post['id'], $a));
    }

    public function test_non_friend_can_like_and_comment_on_public_post(): void
    {
        [$a, $accA] = $this->makeUser('a');
        [$b] = $this->makeUser('b');

        $post = FeedService::post($a, $accA, 'Open to everyone');
        $this->postIds[] = (int) $post['id'];

        $liked = FeedService::toggleLike((int) $post['id'], $b);
        $this->assertTrue($liked);

        $reloaded = FeedService::find((int) $post['id'], $b);
        $this->assertSame(1, (int) $reloaded['like_count']);
        $this->assertTrue((bool) $reloaded['liked_by_me']);

        $comment = FeedService::comment((int) $post['id'], $b, 'Nice dive!');
        $this->assertSame('Nice dive!', $comment['body']);
    }

    public function test_toggle_like_twice_removes_it(): void
    {
        [$a, $accA] = $this->makeUser('a');

        $post = FeedService::post($a, $accA, 'Like me twice');
        $this->postIds[] = (int) $post['id'];

        FeedService::toggleLike((int) $post['id'], $a);
        $unliked = FeedService::toggleLike((int) $post['id'], $a);

        $this->assertFalse($unliked);
        $reloaded = FeedService::find((int) $post['id'], $a);
        $this->assertSame(0, (int) $reloaded['like_count']);
    }

    public function test_cannot_interact_with_a_friends_only_post_you_cannot_see(): void
    {
        [$a, $accA] = $this->makeUser('a');
        [$c] = $this->makeUser('c');

        $post = FeedService::post($a, $accA, 'Not for you', 'friends');
        $this->postIds[] = (int) $post['id'];

        $this->expectException(\InvalidArgumentException::class);
        FeedService::comment((int) $post['id'], $c, 'Sneaky comment');
    }

    public function test_delete_comment_only_by_its_author(): void
    {
        [$a, $accA] = $this->makeUser('a');
        [$b] = $this->makeUser('b');

        $post = FeedService::post($a, $accA, 'Comment thread');
        $this->postIds[] = (int) $post['id'];
        $comment = FeedService::comment((int) $post['id'], $b, 'My comment');

        $this->assertFalse(FeedService::deleteComment((int) $comment['id'], $a));
        $this->assertTrue(FeedService::deleteComment((int) $comment['id'], $b));
    }

    public function test_delete_post_only_by_its_author(): void
    {
        [$a, $accA] = $this->makeUser('a');
        [$b] = $this->makeUser('b');

        $post = FeedService::post($a, $accA, 'Delete me');
        $this->postIds[] = (int) $post['id'];

        $this->assertFalse(FeedService::deletePost((int) $post['id'], $b));
        $this->assertTrue(FeedService::deletePost((int) $post['id'], $a));
        $this->postIds = array_diff($this->postIds, [(int) $post['id']]);
    }

    private function makeDive(int $accountId, int $userId, array $overrides = []): int
    {
        $pdo = Connection::pdo();
        $input = array_merge([
            'dive_date' => '2026-01-15',
            'dive_site_name' => 'Feed Test Reef',
            'duration_minutes' => 40,
            'max_depth' => 18,
            'buddy' => 'Test Buddy',
        ], $overrides);
        $dive = DiveService::create($accountId, $userId, $input, 'metric');
        $diveId = (int) $dive['id'];
        $this->diveIds[] = $diveId;

        return $diveId;
    }

    private function makeTrip(int $accountId, int $userId, array $overrides = []): int
    {
        $input = array_merge([
            'name' => 'Feed Test Trip',
            'destination' => 'Feed Test Destination',
            'country' => 'Testland',
        ], $overrides);
        $trip = TripService::create($accountId, $userId, $input);
        $tripId = (int) $trip['id'];
        $this->tripIds[] = $tripId;

        return $tripId;
    }

    public function test_share_rejects_unsupported_type(): void
    {
        [$a, $accA] = $this->makeUser('a');

        $this->expectException(\InvalidArgumentException::class);
        FeedService::share($a, $accA, 'certification', 1, null);
    }

    public function test_share_rejects_entity_not_owned_by_account(): void
    {
        [$a, $accA] = $this->makeUser('a');
        [$b, $accB] = $this->makeUser('b');
        $diveOfB = $this->makeDive($accB, $b);

        $this->expectException(\InvalidArgumentException::class);
        FeedService::share($a, $accA, 'dive', $diveOfB, null);
    }

    public function test_share_dive_renders_safe_projection(): void
    {
        [$a, $accA] = $this->makeUser('a');
        $diveId = $this->makeDive($accA, $a, ['dive_site_name' => 'Marker Reef', 'buddy' => 'Marker Buddy']);

        $post = FeedService::share($a, $accA, 'dive', $diveId, 'Great dive!');
        $this->postIds[] = (int) $post['id'];

        $this->assertSame('dive', $post['post_type']);
        $this->assertSame('Great dive!', $post['body']);
        $this->assertNotNull($post['shared']);
        $this->assertSame('dive', $post['shared']['type']);
        $this->assertSame('Marker Reef', $post['shared']['siteName']);
        $this->assertSame('Marker Buddy', $post['shared']['buddy']);

        // Confirm it also shows up correctly through the timeline, not just find().
        $timeline = FeedService::timelineFor($a);
        $timelinePost = current(array_filter($timeline, static fn ($p) => (int) $p['id'] === (int) $post['id']));
        $this->assertNotFalse($timelinePost);
        $this->assertSame('Marker Reef', $timelinePost['shared']['siteName']);
    }

    public function test_share_trip_never_exposes_costs_or_sensitive_fields(): void
    {
        [$a, $accA] = $this->makeUser('a');
        $tripId = $this->makeTrip($accA, $a, [
            'insurance_policy_number' => 'SECRET-POLICY-99999',
            'emergency_fund_amount' => '12345.00',
            'backup_payment_method' => 'SECRET-CARD-ENDING-4242',
            'contacts' => 'SECRET-CONTACT-PHONE-0000000000',
            'passport_expiry' => '2030-01-01',
        ]);
        TripService::addCost($tripId, $accA, ['category' => 'Flights', 'amount' => '999999.00', 'description' => 'SECRET-COST-LINE']);

        $post = FeedService::share($a, $accA, 'trip', $tripId, null);
        $this->postIds[] = (int) $post['id'];

        $this->assertSame('trip', $post['shared']['type']);
        $this->assertArrayNotHasKey('total_cost', $post['shared']);
        $this->assertArrayNotHasKey('insurance_policy_number', $post['shared']);
        $this->assertArrayNotHasKey('emergency_fund_amount', $post['shared']);
        $this->assertArrayNotHasKey('backup_payment_method', $post['shared']);
        $this->assertArrayNotHasKey('contacts', $post['shared']);

        // Belt and braces: none of the planted secret values appear anywhere
        // in the rendered bundle, under any key, once JSON-encoded.
        $encoded = json_encode($post['shared']);
        $this->assertStringNotContainsString('SECRET-POLICY-99999', $encoded);
        $this->assertStringNotContainsString('12345', $encoded);
        $this->assertStringNotContainsString('SECRET-CARD-ENDING-4242', $encoded);
        $this->assertStringNotContainsString('SECRET-CONTACT-PHONE-0000000000', $encoded);
        $this->assertStringNotContainsString('999999', $encoded);
        $this->assertStringNotContainsString('SECRET-COST-LINE', $encoded);
        $this->assertStringNotContainsString('2030-01-01', $encoded);
    }

    public function test_share_trip_includes_safe_fields(): void
    {
        [$a, $accA] = $this->makeUser('a');
        $tripId = $this->makeTrip($accA, $a, ['destination' => 'Safe Destination', 'final_rating' => 5, 'would_return' => true]);
        $this->makeDive($accA, $a, ['trip_id' => $tripId]);

        $post = FeedService::share($a, $accA, 'trip', $tripId, null);
        $this->postIds[] = (int) $post['id'];

        $this->assertSame('Safe Destination', $post['shared']['destination']);
        $this->assertSame(5, $post['shared']['finalRating']);
        $this->assertTrue($post['shared']['wouldReturn']);
        $this->assertSame(1, $post['shared']['diveCount']);
    }

    public function test_shared_post_deleted_entity_renders_null_gracefully(): void
    {
        [$a, $accA] = $this->makeUser('a');
        $diveId = $this->makeDive($accA, $a);

        $post = FeedService::share($a, $accA, 'dive', $diveId, null);
        $this->postIds[] = (int) $post['id'];

        DiveService::delete($diveId, $accA, $a);
        $this->diveIds = array_diff($this->diveIds, [$diveId]);

        $reloaded = FeedService::find((int) $post['id'], $a);
        $this->assertNull($reloaded['shared']);
    }
}
