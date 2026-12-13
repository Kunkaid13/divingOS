<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateSpeciesTables extends AbstractMigration
{
    public function change(): void
    {
        $species = $this->table('species', ['id' => 'id', 'signed' => false]);
        $species
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('common_name', 'string', ['limit' => 150])
            ->addColumn('scientific_name', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('category', 'string', ['limit' => 30, 'null' => true])
            ->addColumn('description', 'text', ['null' => true])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['account_id'])
            ->create();

        // "First sighting" and "number of encounters" (brief §12) are
        // MIN(encounter_date)/COUNT(*) over this table, never stored on
        // `species` itself. dive_id is nullable — a sighting doesn't have
        // to be tied to a logged dive.
        $encounters = $this->table('species_encounters', ['id' => 'id', 'signed' => false]);
        $encounters
            ->addColumn('species_id', 'integer', ['signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('dive_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('encounter_date', 'date')
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('species_id', 'species', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('dive_id', 'dives', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['species_id'])
            ->create();

        $this->execute("UPDATE modules SET status = 'active', updated_at = NOW() WHERE `key` = 'species.tracking'");
    }
}
