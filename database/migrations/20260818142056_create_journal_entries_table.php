<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateJournalEntriesTable extends AbstractMigration
{
    public function change(): void
    {
        $entries = $this->table('journal_entries', ['id' => 'id', 'signed' => false]);
        $entries
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('dive_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('title', 'string', ['limit' => 150])
            ->addColumn('body', 'text')
            ->addColumn('highlights', 'text', ['null' => true])
            ->addColumn('lessons_learned', 'text', ['null' => true])
            ->addColumn('rating', 'tinyinteger', ['signed' => false, 'null' => true])
            ->addColumn('visibility', 'string', ['limit' => 10, 'default' => 'private'])
            ->addColumn('share_token', 'string', ['limit' => 40])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('dive_id', 'dives', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['account_id'])
            ->addIndex(['share_token'], ['unique' => true])
            ->create();

        $this->execute("UPDATE modules SET status = 'active', updated_at = NOW() WHERE `key` = 'journal'");
    }
}
