<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Trip Album §17 "Expedition Debrief" wants a final rating and a
 * would-return flag — genuinely new facts (not derivable from anything
 * else) that the Trip Planning template didn't ask for, so they weren't
 * added then. Both nullable: an unrated trip simply omits them from the
 * debrief, same empty-state rule as everywhere else in the album.
 */
final class AddDebriefRatingToTrips extends AbstractMigration
{
    public function change(): void
    {
        $this->table('trips')
            ->addColumn('final_rating', 'integer', ['null' => true, 'after' => 'lessons_learned'])
            ->addColumn('would_return', 'boolean', ['null' => true, 'after' => 'final_rating'])
            ->update();
    }
}
