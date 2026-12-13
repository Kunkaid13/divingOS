<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateEquipmentAndMaintenanceTables extends AbstractMigration
{
    public function change(): void
    {
        $equipment = $this->table('equipment', ['id' => 'id', 'signed' => false]);
        $equipment
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('equipment_type', 'string', ['limit' => 60])
            ->addColumn('manufacturer', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('model', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('serial_number', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('purchase_date', 'date', ['null' => true])
            ->addColumn('purchase_price', 'decimal', ['precision' => 9, 'scale' => 2, 'null' => true])
            ->addColumn('warranty_expires', 'date', ['null' => true])
            ->addColumn('supplier', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('status', 'string', ['limit' => 20, 'default' => 'Active'])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['account_id'])
            ->create();

        // Brief §10: "Equipment should be linkable to individual dives."
        // Dive count is COUNT(*) on this, never stored on `equipment`.
        $diveEquipment = $this->table('dive_equipment', ['id' => 'id', 'signed' => false]);
        $diveEquipment
            ->addColumn('dive_id', 'integer', ['signed' => false])
            ->addColumn('equipment_id', 'integer', ['signed' => false])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('dive_id', 'dives', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('equipment_id', 'equipment', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['dive_id', 'equipment_id'], ['unique' => true])
            ->create();

        // Related but separate from `equipment` (brief §11). account_id is
        // denormalized here (derivable via equipment_id) purely so every
        // table keeps the same direct tenant-isolation column the rest of
        // the app already relies on.
        $maintenance = $this->table('equipment_maintenance', ['id' => 'id', 'signed' => false]);
        $maintenance
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('equipment_id', 'integer', ['signed' => false])
            ->addColumn('maintenance_type', 'string', ['limit' => 30])
            ->addColumn('provider', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('service_date', 'date')
            ->addColumn('cost', 'decimal', ['precision' => 9, 'scale' => 2, 'null' => true])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('next_due_date', 'date', ['null' => true])
            ->addColumn('service_interval_days', 'integer', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('equipment_id', 'equipment', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['equipment_id', 'next_due_date'])
            ->create();

        $this->execute("UPDATE modules SET status = 'active', updated_at = NOW() WHERE `key` IN ('equipment.inventory', 'equipment.maintenance')");
    }
}
