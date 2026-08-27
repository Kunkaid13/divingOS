<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class RedesignSpeciesAsPokedex extends AbstractMigration
{
    public function change(): void
    {
        // --- species: catalogue (account_id NULL) vs private entries ---
        $species = $this->table('species');
        $species
            ->changeColumn('account_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('parent_species_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'id'])
            ->addColumn('is_group', 'boolean', ['default' => false, 'after' => 'parent_species_id'])
            ->addColumn('family', 'string', ['limit' => 100, 'null' => true, 'after' => 'category'])
            ->addColumn('habitat', 'string', ['limit' => 150, 'null' => true, 'after' => 'description'])
            ->addColumn('depth_range_min_m', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true, 'after' => 'habitat'])
            ->addColumn('depth_range_max_m', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true, 'after' => 'depth_range_min_m'])
            ->addColumn('geographic_distribution', 'text', ['null' => true, 'after' => 'depth_range_max_m'])
            ->addColumn('identification_notes', 'text', ['null' => true, 'after' => 'geographic_distribution'])
            ->addColumn('similar_species', 'text', ['null' => true, 'after' => 'identification_notes'])
            ->addColumn('typical_encounter_info', 'text', ['null' => true, 'after' => 'similar_species'])
            ->addColumn('conservation_status', 'string', ['limit' => 40, 'null' => true, 'after' => 'typical_encounter_info'])
            ->addColumn('difficulty', 'string', ['limit' => 20, 'null' => true, 'after' => 'conservation_status'])
            ->addColumn('review_status', 'string', ['limit' => 10, 'default' => 'pending', 'after' => 'notes'])
            ->addColumn('created_by_user_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'review_status'])
            ->addColumn('promoted_from_account_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'created_by_user_id'])
            ->addColumn('promoted_by_user_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'promoted_from_account_id'])
            ->addColumn('promoted_at', 'datetime', ['null' => true, 'after' => 'promoted_by_user_id'])
            ->addForeignKey('parent_species_id', 'species', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addForeignKey('created_by_user_id', 'users', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addForeignKey('promoted_from_account_id', 'accounts', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addForeignKey('promoted_by_user_id', 'users', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['review_status'])
            ->update();

        // Backfill provenance on existing (Stage 7 test) rows — private,
        // account_id untouched, nothing deleted or reset.
        $this->execute(
            'UPDATE species s
             JOIN accounts a ON a.id = s.account_id
             SET s.created_by_user_id = a.owner_user_id
             WHERE s.account_id IS NOT NULL'
        );

        // --- species_encounters: optional direct site tag for non-dive sightings ---
        $this->table('species_encounters')
            ->addColumn('dive_site_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'dive_id'])
            ->addForeignKey('dive_site_id', 'dive_sites', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->update();

        // --- aliases / scientific-name revisions ---
        $this->table('species_aliases', ['id' => 'id', 'signed' => false])
            ->addColumn('species_id', 'integer', ['signed' => false])
            ->addColumn('common_name', 'string', ['limit' => 150])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('species_id', 'species', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['species_id'])
            ->create();

        $this->table('species_scientific_names', ['id' => 'id', 'signed' => false])
            ->addColumn('species_id', 'integer', ['signed' => false])
            ->addColumn('scientific_name', 'string', ['limit' => 150])
            ->addColumn('is_current', 'boolean', ['default' => true])
            ->addColumn('note', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('species_id', 'species', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['species_id'])
            ->create();

        // --- per-account tracking: the ONE genuinely stored user-intent field (is_wanted) ---
        $this->table('species_tracking', ['id' => 'id', 'signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('species_id', 'integer', ['signed' => false])
            ->addColumn('is_wanted', 'boolean', ['default' => false])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('species_id', 'species', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['account_id', 'species_id'], ['unique' => true])
            ->create();

        // --- species goals (e.g. "See 100 species") ---
        $this->table('species_goals', ['id' => 'id', 'signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('title', 'string', ['limit' => 150])
            ->addColumn('target_count', 'integer', ['signed' => false])
            ->addColumn('category_filter', 'string', ['limit' => 30, 'null' => true])
            ->addColumn('target_date', 'date', ['null' => true])
            ->addColumn('status', 'string', ['limit' => 20, 'default' => 'active'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['account_id'])
            ->create();
    }
}
