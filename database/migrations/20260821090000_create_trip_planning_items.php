<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateTripPlanningItems extends AbstractMigration
{
    public function change(): void
    {
        // A real planning checklist per trip (user-requested, reorganized
        // from a raw brain-dump list into a 4-phase process: Destination &
        // Goals / Research / Budget & Savings / Travel & Safety Admin — see
        // TripService::PLANNING_SECTIONS/DEFAULT_PLANNING_ITEMS). Same
        // shape as the existing trip_packing_items (item text + a done
        // flag), plus a `section` column to group items and a `sort_order`
        // so the seeded default order is preserved regardless of id.
        $items = $this->table('trip_planning_items', ['id' => 'id', 'signed' => false]);
        $items
            ->addColumn('trip_id', 'integer', ['signed' => false])
            ->addColumn('section', 'string', ['limit' => 60])
            ->addColumn('item_text', 'string', ['limit' => 150])
            ->addColumn('is_done', 'boolean', ['default' => false])
            ->addColumn('sort_order', 'integer', ['default' => 0])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('trip_id', 'trips', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['trip_id'])
            ->create();
    }
}
