<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateSocialFriendsAndFeedTables extends AbstractMigration
{
    public function change(): void
    {
        // --- Friends (Stage 12a, added per explicit user request — not in
        // the original developer brief). Mutual request/accept, confirmed by
        // the user as Facebook-style rather than a one-way follow. Deliberately
        // user-level (requester/addressee are users, not accounts) — a
        // person's social graph belongs to their login identity, not
        // whichever account context they happen to be diving under.
        // Discovery ("search everyone") is open — the connection itself
        // still requires acceptance, enforced by `status` staying 'pending'
        // until the addressee acts.
        $friendships = $this->table('friendships', ['id' => 'id', 'signed' => false]);
        $friendships
            ->addColumn('requester_user_id', 'integer', ['signed' => false])
            ->addColumn('addressee_user_id', 'integer', ['signed' => false])
            ->addColumn('status', 'enum', ['values' => ['pending', 'accepted', 'declined', 'blocked'], 'default' => 'pending'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('responded_at', 'datetime', ['null' => true])
            ->addForeignKey('requester_user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('addressee_user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            // Only blocks the exact same requester->addressee pair from a second
            // row; the reverse direction is checked in FriendService itself
            // (a request from B while A's request to B is still pending is
            // treated as mutual interest and auto-accepted, not a DB-level dupe).
            ->addIndex(['requester_user_id', 'addressee_user_id'], ['unique' => true])
            ->addIndex(['addressee_user_id'])
            ->create();

        // --- Feed (Stage 12a). Global by default per the user's explicit
        // request ("a global feed that anyone can see") — every post is
        // visible platform-wide unless the author narrows it to 'friends'.
        // entity_type/entity_id is the same nullable polymorphic convention
        // `media` already uses; manual posts (the only kind built so far —
        // see FeedService) leave both null. post_type's non-manual values
        // are reserved for Part 5 (opt-in "Share to feed" from a dive/trip/
        // certification/species/goal/bucket-list item) and are not written
        // by any code yet.
        $feedPosts = $this->table('feed_posts', ['id' => 'id', 'signed' => false]);
        $feedPosts
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('post_type', 'enum', [
                'values' => ['manual', 'dive', 'trip', 'certification', 'species', 'goal', 'bucket_list'],
                'default' => 'manual',
            ])
            ->addColumn('entity_type', 'string', ['limit' => 30, 'null' => true])
            ->addColumn('entity_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('body', 'text', ['null' => true])
            ->addColumn('visibility', 'enum', ['values' => ['public', 'friends'], 'default' => 'public'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['user_id'])
            ->addIndex(['created_at'])
            ->create();

        $feedPostLikes = $this->table('feed_post_likes', ['id' => 'id', 'signed' => false]);
        $feedPostLikes
            ->addColumn('feed_post_id', 'integer', ['signed' => false])
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('feed_post_id', 'feed_posts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['feed_post_id', 'user_id'], ['unique' => true])
            ->create();

        $feedPostComments = $this->table('feed_post_comments', ['id' => 'id', 'signed' => false]);
        $feedPostComments
            ->addColumn('feed_post_id', 'integer', ['signed' => false])
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('body', 'text')
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('feed_post_id', 'feed_posts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['feed_post_id'])
            ->create();
    }
}
