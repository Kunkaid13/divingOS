<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddDiveMasterWaterBodySignatures extends AbstractMigration
{
    public function change(): void
    {
        // Dive Master is a distinct role from Buddy (e.g. a supervising
        // instructor/DM on a training or certification dive vs. a peer
        // buddy) — a second free-text field alongside the existing one.
        $this->table('dives')
            ->addColumn('dive_master', 'string', ['limit' => 150, 'null' => true, 'after' => 'buddy'])
            ->update();

        // Ocean vs. Landlocked is a property of the location, not of one
        // specific dive at it — lives on the site, same as site_type/
        // country/typical depth, so it's entered once and every dive at
        // that site inherits it (fetched via a join, never duplicated).
        $this->table('dive_sites')
            ->addColumn('water_body_type', 'string', ['limit' => 20, 'null' => true, 'after' => 'site_type'])
            ->update();

        // Buddy/dive-master sign-off (brief-adjacent addition, matches how
        // most mobile dive-log apps capture this): the signature image
        // itself is stored as an ordinary `media` row (entity_type=
        // 'dive_signature') so it reuses the existing storage/streaming/
        // deletion machinery unmodified — this table only adds the
        // semantic layer (which dive, which role, who, when).
        $signatures = $this->table('dive_signatures', ['id' => 'id', 'signed' => false]);
        $signatures
            ->addColumn('dive_id', 'integer', ['signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('role', 'string', ['limit' => 20])
            ->addColumn('signer_name', 'string', ['limit' => 150])
            ->addColumn('media_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('signed_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('dive_id', 'dives', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('media_id', 'media', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['dive_id', 'role'], ['unique' => true])
            ->create();
    }
}
