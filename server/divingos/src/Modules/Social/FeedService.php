<?php

declare(strict_types=1);

namespace DivingOS\Modules\Social;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\Media\MediaService;
use DivingOS\Modules\Species\SpeciesEncounterService;
use DivingOS\Modules\Trips\TripAlbumService;
use DivingOS\Modules\Trips\TripService;

/**
 * The social feed (Stage 12a — not in the original developer brief, added
 * per explicit user request). Global by default: the user's own words were
 * "there should be a global feed that anyone can see" — every post is
 * visible platform-wide unless the author narrows it to 'friends'.
 *
 * Manual (free-text) posts, plus opt-in "Share to feed" for dives and trips
 * (`share()` below). Nothing shares automatically — a post only exists
 * because someone chose to create it. Each shareable type is rendered
 * through an explicit **allow-list** projection (`renderDive()`/
 * `renderTrip()`), not a block-list of what to hide — the trip projection
 * in particular never selects `trip_costs`/`trip_budget_categories`/the
 * Safety & Insurance/Travel Documentation columns at all, per the user's
 * explicit instruction ("when a trip is posted remove the costing"), so
 * there's no sensitive column left to accidentally leak even as the trips
 * table grows more fields later.
 */
final class FeedService
{
    public const VISIBILITIES = ['public', 'friends'];
    public const SHAREABLE_TYPES = ['dive', 'trip'];

    public static function post(int $userId, int $accountId, string $body, string $visibility = 'public'): array
    {
        $body = trim($body);
        if ($body === '') {
            throw new \InvalidArgumentException('Post cannot be empty.');
        }
        if (!in_array($visibility, self::VISIBILITIES, true)) {
            $visibility = 'public';
        }

        $pdo = Connection::pdo();
        $pdo->prepare(
            "INSERT INTO feed_posts (user_id, account_id, post_type, body, visibility, created_at)
             VALUES (?, ?, 'manual', ?, ?, NOW())"
        )->execute([$userId, $accountId, $body, $visibility]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('feed.posted', $accountId, $userId, 'feed_post', $id);

        return self::find($id, $userId);
    }

    /**
     * Shares an existing dive or trip to the feed. $entityId must belong to
     * $accountId — never trusts the caller's say-so. $caption is the
     * sharer's own optional words alongside it (same free-text-is-on-them
     * principle as a manual post's body).
     *
     * @throws \InvalidArgumentException
     */
    public static function share(int $userId, int $accountId, string $postType, int $entityId, ?string $caption, string $visibility = 'public'): array
    {
        if (!in_array($postType, self::SHAREABLE_TYPES, true)) {
            throw new \InvalidArgumentException('This cannot be shared to the feed.');
        }
        if (!in_array($visibility, self::VISIBILITIES, true)) {
            $visibility = 'public';
        }

        $owned = $postType === 'dive'
            ? DiveService::find($entityId, $accountId) !== null
            : TripService::find($entityId, $accountId) !== null;
        if (!$owned) {
            throw new \InvalidArgumentException('Not found.');
        }

        $caption = $caption !== null ? trim($caption) : null;
        if ($caption === '') {
            $caption = null;
        }

        $pdo = Connection::pdo();
        $pdo->prepare(
            'INSERT INTO feed_posts (user_id, account_id, post_type, entity_type, entity_id, body, visibility, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
        )->execute([$userId, $accountId, $postType, $postType, $entityId, $caption, $visibility]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('feed.shared', $accountId, $userId, 'feed_post', $id, ['shared_type' => $postType, 'entity_id' => $entityId]);

        return self::find($id, $userId);
    }

    public static function find(int $id, int $viewerUserId, string $measurementSystem = 'metric'): ?array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT p.*, u.name AS author_name,
                    (SELECT COUNT(*) FROM feed_post_likes l WHERE l.feed_post_id = p.id) AS like_count,
                    EXISTS(SELECT 1 FROM feed_post_likes l WHERE l.feed_post_id = p.id AND l.user_id = ?) AS liked_by_me
             FROM feed_posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.id = ?"
        );
        $stmt->execute([$viewerUserId, $id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        if (!self::visibleTo($row, $viewerUserId)) {
            return null;
        }

        $row['shared'] = self::renderShared($row, $measurementSystem);

        return $row;
    }

    /**
     * Resolves a shared dive/trip post's safe display bundle. Always
     * rendered from the *post's own* account_id — a shared item is meant to
     * be readable by friends/the public regardless of which account the
     * viewer happens to be logged in under, not re-scoped to the viewer.
     */
    private static function renderShared(array $post, string $measurementSystem): ?array
    {
        if ($post['entity_type'] === null || $post['entity_id'] === null) {
            return null;
        }

        $ownerAccountId = (int) $post['account_id'];

        return match ($post['post_type']) {
            'dive' => self::renderDive((int) $post['entity_id'], $ownerAccountId, $measurementSystem),
            'trip' => self::renderTrip((int) $post['entity_id'], $ownerAccountId),
            default => null,
        };
    }

    /**
     * Allow-list for a shared dive: site, date, depth/duration/conditions
     * readouts (reusing DiveService::toDisplay() unchanged — the feed can
     * never disagree with the dive's own page), buddy tag, species seen,
     * photos. Nothing on a dive is sensitive by the user's own rule, so
     * this one is a straightforward reuse, not a fresh redaction exercise.
     */
    private static function renderDive(int $diveId, int $accountId, string $measurementSystem): ?array
    {
        $dive = DiveService::find($diveId, $accountId);
        if ($dive === null) {
            return null; // deleted since it was shared
        }
        $display = DiveService::toDisplay($dive, $measurementSystem);

        return [
            'type' => 'dive',
            'diveId' => $diveId,
            'diveNumber' => $display['dive_number'],
            'diveDate' => $display['dive_date'],
            'siteName' => $display['dive_site_name'],
            'maxDepth' => $display['max_depth_display'],
            'depthLabel' => $display['depth_label'],
            'durationMinutes' => $display['duration_minutes'],
            'waterTemp' => $display['water_temp_display'],
            'tempLabel' => $display['temp_label'],
            'conditions' => array_filter([
                $display['current'] ?? null,
                $display['swell'] ?? null,
                $display['surface_conditions'] ?? null,
                $display['weather'] ?? null,
            ]),
            'buddy' => $display['buddy'],
            'speciesSeen' => SpeciesEncounterService::speciesForDive($diveId, $accountId),
            'photos' => MediaService::listForAccount($accountId, 'dive', $diveId),
        ];
    }

    /**
     * Allow-list for a shared trip: destination, dates, dive count, hero
     * photo, debrief rating. Deliberately never touches `trip_costs`/
     * `trip_budget_categories`, and never selects any Safety & Insurance or
     * Travel Documentation column on `trips` itself (policy numbers, exact
     * document dates, emergency fund amount, etc.) — per the user's
     * explicit instruction to strip costing from a shared trip, applied as
     * a structural exclusion (fields never queried) rather than a filter
     * that could later be forgotten. Same category of guarantee
     * `TripAlbumService::safetySummary()` already gives the Trip Album.
     */
    private static function renderTrip(int $tripId, int $accountId): ?array
    {
        $trip = TripService::find($tripId, $accountId);
        if ($trip === null) {
            return null; // deleted since it was shared
        }
        $summary = TripService::summary($tripId, $accountId);
        $hero = TripAlbumService::heroImage($tripId, $accountId);

        return [
            'type' => 'trip',
            'tripId' => $tripId,
            'name' => $trip['name'],
            'destination' => $trip['destination'],
            'country' => $trip['country'],
            'region' => $trip['region'],
            'startDate' => $trip['start_date'],
            'endDate' => $trip['end_date'],
            'status' => $trip['status'],
            'diveCount' => $summary['dive_count'],
            'sitesVisited' => $summary['sites_visited'],
            'speciesEncountered' => $summary['species_encountered'],
            'finalRating' => $trip['final_rating'] !== null ? (int) $trip['final_rating'] : null,
            'wouldReturn' => $trip['would_return'] === null ? null : (bool) $trip['would_return'],
            'heroMediaId' => $hero['id'] ?? null,
        ];
    }

    private static function visibleTo(array $post, int $viewerUserId): bool
    {
        if ($post['visibility'] === 'public' || (int) $post['user_id'] === $viewerUserId) {
            return true;
        }

        return FriendService::areFriends($viewerUserId, (int) $post['user_id']);
    }

    /**
     * Every public post from anyone, plus the viewer's own posts (any
     * visibility), plus friends-only posts from the viewer's accepted
     * friends — one query, one page, not a separate "friends feed".
     */
    public static function timelineFor(int $viewerUserId, string $measurementSystem = 'metric', int $limit = 50): array
    {
        $friendIds = array_map(static fn (array $f) => (int) $f['id'], FriendService::listFriends($viewerUserId));
        $friendIds[] = $viewerUserId;
        $placeholders = implode(',', array_fill(0, count($friendIds), '?'));

        $stmt = Connection::pdo()->prepare(
            "SELECT p.*, u.name AS author_name,
                    (SELECT COUNT(*) FROM feed_post_likes l WHERE l.feed_post_id = p.id) AS like_count,
                    EXISTS(SELECT 1 FROM feed_post_likes l WHERE l.feed_post_id = p.id AND l.user_id = ?) AS liked_by_me,
                    (SELECT COUNT(*) FROM feed_post_comments c WHERE c.feed_post_id = p.id) AS comment_count
             FROM feed_posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.visibility = 'public' OR p.user_id IN ($placeholders)
             ORDER BY p.created_at DESC, p.id DESC
             LIMIT ?"
        );
        $stmt->execute([$viewerUserId, ...$friendIds, $limit]);
        $posts = $stmt->fetchAll();

        foreach ($posts as &$post) {
            $post['shared'] = self::renderShared($post, $measurementSystem);
        }

        return $posts;
    }

    public static function comments(int $feedPostId): array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT c.*, u.name AS author_name
             FROM feed_post_comments c
             JOIN users u ON u.id = c.user_id
             WHERE c.feed_post_id = ?
             ORDER BY c.created_at ASC"
        );
        $stmt->execute([$feedPostId]);

        return $stmt->fetchAll();
    }

    /** Toggles a like. Returns the new liked state (true = now liked). Rejects if the post isn't visible to $userId. */
    public static function toggleLike(int $feedPostId, int $userId): bool
    {
        if (self::find($feedPostId, $userId) === null) {
            throw new \InvalidArgumentException('Post not found.');
        }

        $pdo = Connection::pdo();
        $existing = $pdo->prepare('SELECT id FROM feed_post_likes WHERE feed_post_id = ? AND user_id = ?');
        $existing->execute([$feedPostId, $userId]);

        if ($existing->fetchColumn() !== false) {
            $pdo->prepare('DELETE FROM feed_post_likes WHERE feed_post_id = ? AND user_id = ?')->execute([$feedPostId, $userId]);

            return false;
        }

        $pdo->prepare('INSERT INTO feed_post_likes (feed_post_id, user_id, created_at) VALUES (?, ?, NOW())')->execute([$feedPostId, $userId]);

        return true;
    }

    public static function comment(int $feedPostId, int $userId, string $body): array
    {
        $body = trim($body);
        if ($body === '') {
            throw new \InvalidArgumentException('Comment cannot be empty.');
        }
        if (self::find($feedPostId, $userId) === null) {
            throw new \InvalidArgumentException('Post not found.');
        }

        $pdo = Connection::pdo();
        $pdo->prepare('INSERT INTO feed_post_comments (feed_post_id, user_id, body, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$feedPostId, $userId, $body]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('feed.commented', null, $userId, 'feed_post_comment', $id);

        $stmt = $pdo->prepare(
            "SELECT c.*, u.name AS author_name FROM feed_post_comments c JOIN users u ON u.id = c.user_id WHERE c.id = ?"
        );
        $stmt->execute([$id]);

        return $stmt->fetch();
    }

    /** Only the comment's own author may delete it. */
    public static function deleteComment(int $commentId, int $userId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM feed_post_comments WHERE id = ? AND user_id = ?');
        $stmt->execute([$commentId, $userId]);

        return $stmt->rowCount() > 0;
    }

    /** Only the post's own author may delete it. */
    public static function deletePost(int $feedPostId, int $userId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM feed_posts WHERE id = ? AND user_id = ?');
        $stmt->execute([$feedPostId, $userId]);

        if ($stmt->rowCount() > 0) {
            AuditLogger::log('feed.deleted', null, $userId, 'feed_post', $feedPostId);

            return true;
        }

        return false;
    }
}
