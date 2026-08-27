<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateCertificationsGoalsBucketlistTables extends AbstractMigration
{
    public function change(): void
    {
        // --- Certification Tracker (brief §15) ---
        // "Build a progression path" (Open Water -> Advanced -> Rescue -> ...)
        // is a self-referential link on the holder's own certifications, not
        // a separate curriculum/prerequisite table — CertificationService
        // walks previous_certification_id to render the chain.
        $certifications = $this->table('certifications', ['id' => 'id', 'signed' => false]);
        $certifications
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('agency', 'string', ['limit' => 60, 'null' => true])
            ->addColumn('name', 'string', ['limit' => 150])
            ->addColumn('certification_number', 'string', ['limit' => 80, 'null' => true])
            ->addColumn('instructor_name', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('issue_date', 'date', ['null' => true])
            ->addColumn('expiry_date', 'date', ['null' => true])
            ->addColumn('previous_certification_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('prerequisites', 'text', ['null' => true])
            ->addColumn('skills', 'text', ['null' => true])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('previous_certification_id', 'certifications', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['account_id'])
            ->create();

        // --- Goals (brief §16, the quantifiable half) ---
        // Scoped to targets with real, derivable progress from data already
        // in the app (dive count, a specific dive type's count, trip count,
        // a specific certification) plus a manually-tracked 'custom' type
        // for anything else (e.g. "get comfortable with a skill"). Progress
        // and completion date are computed at display time for every type
        // except 'custom' — completed_at only gets written for that one,
        // same "store only what can't be derived" principle as
        // species_tracking.is_wanted.
        $goals = $this->table('goals', ['id' => 'id', 'signed' => false]);
        $goals
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('title', 'string', ['limit' => 150])
            ->addColumn('goal_type', 'string', ['limit' => 30])
            ->addColumn('target_count', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('dive_type_filter', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('related_certification_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('target_date', 'date', ['null' => true])
            ->addColumn('status', 'string', ['limit' => 20, 'default' => 'active'])
            ->addColumn('completed_at', 'datetime', ['null' => true])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('related_certification_id', 'certifications', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['account_id'])
            ->create();

        // --- Bucket List (brief §16, the aspirational half) ---
        // Deliberately distinct from Goals: a simple wish-list of one-off
        // "I want to do this someday" items (a place, a wreck, a
        // certification not yet even started, a skill, an experience),
        // marked done manually rather than computed — unlike Goals there's
        // usually no single objective data source to derive "done" from.
        // A completed item can optionally record which dive/trip fulfilled
        // it. Species-specific bucket-list items are intentionally out of
        // scope here — the Species module already has its own Wanted status
        // and species goals; duplicating that would be two conflicting
        // systems tracking the same intent.
        $bucketList = $this->table('bucket_list_items', ['id' => 'id', 'signed' => false]);
        $bucketList
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('title', 'string', ['limit' => 150])
            ->addColumn('category', 'string', ['limit' => 30])
            ->addColumn('location_text', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('linked_dive_site_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('priority', 'string', ['limit' => 20, 'default' => 'Someday'])
            ->addColumn('target_date', 'date', ['null' => true])
            ->addColumn('status', 'string', ['limit' => 20, 'default' => 'not_started'])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('achieved_at', 'datetime', ['null' => true])
            ->addColumn('linked_dive_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('linked_dive_site_id', 'dive_sites', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addForeignKey('linked_dive_id', 'dives', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['account_id'])
            ->create();

        $this->execute("UPDATE modules SET status = 'active', updated_at = NOW() WHERE `key` IN ('certifications', 'goals', 'bucket.list')");
    }
}
