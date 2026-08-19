<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateTripPlanningTables extends AbstractMigration
{
    public function change(): void
    {
        $trips = $this->table('trips', ['id' => 'id', 'signed' => false]);
        $trips
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 150])
            ->addColumn('start_date', 'date', ['null' => true])
            ->addColumn('end_date', 'date', ['null' => true])
            ->addColumn('destination', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('accommodation', 'text', ['null' => true])
            ->addColumn('transport', 'text', ['null' => true])
            ->addColumn('dive_operator', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('bookings', 'text', ['null' => true])
            ->addColumn('contacts', 'text', ['null' => true])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('status', 'string', ['limit' => 20, 'default' => 'Planning'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['account_id'])
            ->create();

        // Trustworthy "Total cost" summary (brief §9) = SUM() over real line
        // items, not a manually-typed number someone forgets to update.
        $costs = $this->table('trip_costs', ['id' => 'id', 'signed' => false]);
        $costs
            ->addColumn('trip_id', 'integer', ['signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('category', 'string', ['limit' => 30])
            ->addColumn('description', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('amount', 'decimal', ['precision' => 9, 'scale' => 2])
            ->addColumn('cost_date', 'date', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('trip_id', 'trips', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['trip_id'])
            ->create();

        $packing = $this->table('trip_packing_items', ['id' => 'id', 'signed' => false]);
        $packing
            ->addColumn('trip_id', 'integer', ['signed' => false])
            ->addColumn('item_name', 'string', ['limit' => 150])
            ->addColumn('is_packed', 'boolean', ['default' => false])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('trip_id', 'trips', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['trip_id'])
            ->create();

        // Same relationship pattern as dive_site_id/dive_equipment: a dive
        // created ahead of time with a future date IS the "planned dive" —
        // no separate stored concept needed (brief §9 planned vs completed).
        $this->table('dives')
            ->addColumn('trip_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'dive_site_id'])
            ->addForeignKey('trip_id', 'trips', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->update();

        $this->execute("UPDATE modules SET status = 'active', updated_at = NOW() WHERE `key` = 'trip.planning'");
    }
}
