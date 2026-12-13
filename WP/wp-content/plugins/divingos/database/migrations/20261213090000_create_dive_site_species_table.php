<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Marine life known at a dive site ("what can I see here?"), separate from
 * species_encounters (what the diver actually saw on a dive). Account-scoped
 * like the dive_sites row it belongs to.
 */
final class CreateDiveSiteSpeciesTable extends AbstractMigration
{
    public function change(): void
    {
        $this->table('dive_site_species', ['id' => 'id', 'signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('dive_site_id', 'integer', ['signed' => false])
            ->addColumn('species_id', 'integer', ['signed' => false])
            ->addColumn('likelihood', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('notes', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('dive_site_id', 'dive_sites', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('species_id', 'species', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['dive_site_id', 'species_id'], ['unique' => true])
            ->addIndex(['species_id'])
            ->create();
    }
}
