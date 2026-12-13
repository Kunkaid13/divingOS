<?php

declare(strict_types=1);

namespace DivingOS\Modules\Social;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;

/**
 * Friends (Stage 12a — not in the original developer brief, added per
 * explicit user request). Mutual request/accept, confirmed Facebook-style
 * rather than a one-way follow. Deliberately user-level, not account-level:
 * a person's social graph belongs to their login identity (`users`), not
 * whichever account context they happen to be diving under.
 *
 * Discovery is intentionally open — the user confirmed "you can search
 * everyone" — but the connection itself always requires the addressee to
 * accept; `search()` never reports someone as a friend until they have.
 */
final class FriendService
{
    /**
     * Any row involving both users, in either direction, or null.
     */
    private static function relationshipRow(int $userA, int $userB): ?array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT * FROM friendships
             WHERE (requester_user_id = ? AND addressee_user_id = ?)
                OR (requester_user_id = ? AND addressee_user_id = ?)'
        );
        $stmt->execute([$userA, $userB, $userB, $userA]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function areFriends(int $userA, int $userB): bool
    {
        $row = self::relationshipRow($userA, $userB);

        return $row !== null && $row['status'] === 'accepted';
    }

    /**
     * 'none' | 'friends' | 'pending_sent' | 'pending_received' | 'declined' | 'blocked'
     * — from $viewerUserId's point of view.
     */
    public static function relationshipState(int $viewerUserId, int $otherUserId): string
    {
        if ($viewerUserId === $otherUserId) {
            return 'self';
        }

        $row = self::relationshipRow($viewerUserId, $otherUserId);
        if ($row === null) {
            return 'none';
        }

        if ($row['status'] === 'accepted') {
            return 'friends';
        }
        if ($row['status'] === 'blocked') {
            return 'blocked';
        }
        if ($row['status'] === 'declined') {
            return 'declined';
        }

        // pending
        return (int) $row['requester_user_id'] === $viewerUserId ? 'pending_sent' : 'pending_received';
    }

    /**
     * Sends a request from $fromUserId to $toUserId. If $toUserId already
     * has a pending request in flight *to* $fromUserId, that's mutual
     * interest — auto-accept it instead of creating a second pending row.
     * A prior 'declined' relationship is reopened (updated back to
     * pending) rather than blocked forever, since people's minds change.
     *
     * @throws \InvalidArgumentException
     */
    public static function sendRequest(int $fromUserId, int $toUserId): array
    {
        if ($fromUserId === $toUserId) {
            throw new \InvalidArgumentException('You cannot friend yourself.');
        }

        $pdo = Connection::pdo();
        $existing = self::relationshipRow($fromUserId, $toUserId);

        if ($existing !== null) {
            if ($existing['status'] === 'accepted') {
                return $existing;
            }
            if ($existing['status'] === 'blocked') {
                throw new \InvalidArgumentException('This request could not be sent.');
            }
            if ($existing['status'] === 'pending' && (int) $existing['requester_user_id'] === $toUserId) {
                // They already asked us — mutual interest, accept immediately.
                return self::respond((int) $existing['id'], $fromUserId, 'accept') ?? $existing;
            }
            if ($existing['status'] === 'pending') {
                return $existing; // already sent, no-op
            }

            // declined — reopen as a fresh pending request from whoever is asking now.
            $pdo->prepare(
                'UPDATE friendships SET requester_user_id = ?, addressee_user_id = ?, status = \'pending\', responded_at = NULL, created_at = NOW() WHERE id = ?'
            )->execute([$fromUserId, $toUserId, $existing['id']]);

            AuditLogger::log('friend.requested', null, $fromUserId, 'friendship', (int) $existing['id']);

            return self::findById((int) $existing['id']);
        }

        $pdo->prepare(
            'INSERT INTO friendships (requester_user_id, addressee_user_id, status, created_at) VALUES (?, ?, \'pending\', NOW())'
        )->execute([$fromUserId, $toUserId]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('friend.requested', null, $fromUserId, 'friendship', $id);

        return self::findById($id);
    }

    /**
     * $action is 'accept' or 'decline'. Only the addressee of a still-pending
     * request may respond. Returns null if the request doesn't exist, isn't
     * pending, or $userId isn't the addressee.
     */
    public static function respond(int $friendshipId, int $userId, string $action): ?array
    {
        if (!in_array($action, ['accept', 'decline'], true)) {
            return null;
        }

        $row = self::findById($friendshipId);
        if ($row === null || $row['status'] !== 'pending' || (int) $row['addressee_user_id'] !== $userId) {
            return null;
        }

        $newStatus = $action === 'accept' ? 'accepted' : 'declined';
        Connection::pdo()
            ->prepare('UPDATE friendships SET status = ?, responded_at = NOW() WHERE id = ?')
            ->execute([$newStatus, $friendshipId]);

        AuditLogger::log('friend.' . $newStatus, null, $userId, 'friendship', $friendshipId);

        return self::findById($friendshipId);
    }

    /**
     * Removes an accepted friendship (either side may do this). No-op if
     * they weren't actually friends.
     */
    public static function remove(int $userId, int $otherUserId): bool
    {
        $row = self::relationshipRow($userId, $otherUserId);
        if ($row === null || $row['status'] !== 'accepted') {
            return false;
        }

        Connection::pdo()->prepare('DELETE FROM friendships WHERE id = ?')->execute([$row['id']]);
        AuditLogger::log('friend.removed', null, $userId, 'friendship', (int) $row['id']);

        return true;
    }

    public static function findById(int $id): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM friendships WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Accepted friends, with basic profile info, name ascending. */
    public static function listFriends(int $userId): array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT u.id, u.name, u.email, f.id AS friendship_id
             FROM friendships f
             JOIN users u ON u.id = IF(f.requester_user_id = ?, f.addressee_user_id, f.requester_user_id)
             WHERE (f.requester_user_id = ? OR f.addressee_user_id = ?) AND f.status = 'accepted'
             ORDER BY u.name ASC"
        );
        $stmt->execute([$userId, $userId, $userId]);

        return $stmt->fetchAll();
    }

    /** Pending requests sent *to* $userId, awaiting their response. */
    public static function pendingIncoming(int $userId): array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT f.id AS friendship_id, f.created_at, u.id AS user_id, u.name, u.email
             FROM friendships f
             JOIN users u ON u.id = f.requester_user_id
             WHERE f.addressee_user_id = ? AND f.status = 'pending'
             ORDER BY f.created_at DESC"
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /** Requests $userId has sent that are still awaiting a response. */
    public static function pendingOutgoing(int $userId): array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT f.id AS friendship_id, f.created_at, u.id AS user_id, u.name, u.email
             FROM friendships f
             JOIN users u ON u.id = f.addressee_user_id
             WHERE f.requester_user_id = ? AND f.status = 'pending'
             ORDER BY f.created_at DESC"
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /**
     * Open directory search by partial name or email match — confirmed by
     * the user ("you can search everyone"). Excludes the searcher and
     * requires at least 2 characters to avoid a full-table scan on every
     * keystroke. Each row is annotated with its relationship state so the
     * UI can show the right action (Add / Requested / Respond / Friends).
     */
    public static function search(string $query, int $excludeUserId, int $limit = 25): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }

        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $query) . '%';
        $stmt = Connection::pdo()->prepare(
            'SELECT id, name, email FROM users
             WHERE id != ? AND (name LIKE ? OR email LIKE ?)
             ORDER BY name ASC
             LIMIT ?'
        );
        $stmt->execute([$excludeUserId, $like, $like, $limit]);
        $users = $stmt->fetchAll();

        foreach ($users as &$user) {
            $user['relationship'] = self::relationshipState($excludeUserId, (int) $user['id']);
            $row = self::relationshipRow($excludeUserId, (int) $user['id']);
            $user['friendship_id'] = $row['id'] ?? null;
        }

        return $users;
    }

    /**
     * "Suggested divers" for the feed sidebar: people who have posted
     * publicly (so they have already chosen to be visible) and who have no
     * friendship row with the viewer yet, most recently active first.
     */
    public static function suggestions(int $userId, int $limit = 5): array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT u.id, u.name, MAX(p.created_at) AS last_post_at, COUNT(p.id) AS public_posts
             FROM feed_posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.visibility = 'public' AND u.id != ? AND u.status = 'active'
               AND NOT EXISTS (
                   SELECT 1 FROM friendships f
                   WHERE (f.requester_user_id = ? AND f.addressee_user_id = u.id)
                      OR (f.addressee_user_id = ? AND f.requester_user_id = u.id)
               )
             GROUP BY u.id, u.name
             ORDER BY last_post_at DESC
             LIMIT ?"
        );
        $stmt->bindValue(1, $userId, \PDO::PARAM_INT);
        $stmt->bindValue(2, $userId, \PDO::PARAM_INT);
        $stmt->bindValue(3, $userId, \PDO::PARAM_INT);
        $stmt->bindValue(4, $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
