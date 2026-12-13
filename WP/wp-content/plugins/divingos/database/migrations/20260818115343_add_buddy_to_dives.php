<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddBuddyToDives extends AbstractMigration
{
    public function change(): void
    {
        $this->table('dives')
            ->addColumn('buddy', 'string', ['limit' => 150, 'null' => true, 'after' => 'entry_method'])
            ->update();
    }
}
