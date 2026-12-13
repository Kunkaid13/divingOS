<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Trip Album §05 "Planning the Journey" wants a real expedition timeline
 * (a dated sequence of planning milestones), but trip_planning_items only
 * ever stored a boolean is_done — there was no "when" to build a timeline
 * from. Rather than fabricate dates for the album, add the one honest
 * fact: the moment an item is actually checked off. Existing checked
 * items stay NULL (no real date exists for them) and simply won't appear
 * on a timeline — same "only new data going forward" precedent used
 * throughout this project — while every item checked off from now on
 * gets a genuine timestamp.
 */
final class AddCompletedAtToTripPlanningItems extends AbstractMigration
{
    public function change(): void
    {
        $this->table('trip_planning_items')
            ->addColumn('completed_at', 'datetime', ['null' => true, 'after' => 'is_done'])
            ->update();
    }
}
