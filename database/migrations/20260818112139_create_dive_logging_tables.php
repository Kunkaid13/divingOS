<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateDiveLoggingTables extends AbstractMigration
{
    public function change(): void
    {
        // Schema-ready for brief §6/§23's later import pipeline. Unused
        // until a device adapter actually writes into it — dives.source
        // and dives.raw_import_id below just point at it.
        $rawImports = $this->table('dive_computer_raw_imports', ['id' => 'id', 'signed' => false]);
        $rawImports
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('device_manufacturer', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('device_model', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('raw_data', 'text', ['null' => true])
            ->addColumn('status', 'enum', ['values' => ['pending', 'normalised', 'rejected'], 'default' => 'pending'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();

        $dives = $this->table('dives', ['id' => 'id', 'signed' => false]);
        $dives
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('dive_number', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('dive_date', 'date')
            ->addColumn('start_time', 'time', ['null' => true])
            ->addColumn('end_time', 'time', ['null' => true])
            ->addColumn('duration_minutes', 'smallinteger', ['signed' => false, 'null' => true])
            ->addColumn('max_depth_m', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true])
            ->addColumn('avg_depth_m', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true])
            ->addColumn('dive_site_name', 'string', ['limit' => 150])
            ->addColumn('access_type', 'enum', ['values' => ['shore', 'boat'], 'null' => true])
            ->addColumn('entry_method', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('dive_type', 'string', ['limit' => 60, 'null' => true])
            ->addColumn('water_temp_c', 'decimal', ['precision' => 4, 'scale' => 1, 'null' => true])
            ->addColumn('air_temp_c', 'decimal', ['precision' => 4, 'scale' => 1, 'null' => true])
            ->addColumn('visibility_m', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true])
            ->addColumn('current', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('swell', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('surface_conditions', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('weather', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('tide', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('gas_type', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('nitrox_percentage', 'tinyinteger', ['signed' => false, 'null' => true])
            ->addColumn('cylinder_size', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true])
            ->addColumn('cylinder_unit', 'string', ['limit' => 10, 'null' => true])
            ->addColumn('start_pressure_bar', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true])
            ->addColumn('end_pressure_bar', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true])
            ->addColumn('ppo2', 'decimal', ['precision' => 3, 'scale' => 2, 'null' => true])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('source', 'enum', ['values' => ['manual', 'computer_import'], 'default' => 'manual'])
            ->addColumn('raw_import_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('raw_import_id', 'dive_computer_raw_imports', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['account_id', 'dive_date'])
            ->addIndex(['account_id', 'dive_number'], ['unique' => true])
            ->create();

        // First real use of the Stage 1 module toggle: flip the seeded
        // manifest row from 'planned' to 'active' now that the module
        // actually does something.
        $this->execute("UPDATE modules SET status = 'active', updated_at = NOW() WHERE `key` = 'dive.logging'");
    }
}
