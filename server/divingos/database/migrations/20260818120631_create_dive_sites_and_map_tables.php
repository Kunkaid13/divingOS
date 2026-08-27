<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateDiveSitesAndMapTables extends AbstractMigration
{
    public function change(): void
    {
        $sites = $this->table('dive_sites', ['id' => 'id', 'signed' => false]);
        $sites
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 150])
            ->addColumn('latitude', 'decimal', ['precision' => 9, 'scale' => 6, 'null' => true])
            ->addColumn('longitude', 'decimal', ['precision' => 9, 'scale' => 6, 'null' => true])
            ->addColumn('country', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('region', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('description', 'text', ['null' => true])
            ->addColumn('site_type', 'string', ['limit' => 40, 'null' => true])
            ->addColumn('typical_depth_m', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true])
            ->addColumn('access_info', 'text', ['null' => true])
            ->addColumn('hazards', 'text', ['null' => true])
            ->addColumn('conditions_notes', 'text', ['null' => true])
            ->addColumn('is_favourite', 'boolean', ['default' => false])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['account_id'])
            ->create();

        $this->table('dives')
            ->addColumn('dive_site_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'account_id'])
            ->addForeignKey('dive_site_id', 'dive_sites', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->update();

        // First real use of the module toggle for two modules at once
        // (brief §5/§8: Maps ships alongside the site entity it visualises).
        $this->execute("UPDATE modules SET status = 'active', updated_at = NOW() WHERE `key` IN ('dive.sites', 'maps')");
    }
}
