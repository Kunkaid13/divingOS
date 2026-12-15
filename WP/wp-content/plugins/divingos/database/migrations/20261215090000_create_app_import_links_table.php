<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Remembers which website record each phone-app record became, so importing
 * a newer export updates that record instead of adding it again.
 * `row_hash` is the app's version at the last import: if it hasn't changed,
 * nothing was edited on the phone since. It is empty for a record that was
 * only exported to the phone so far. `row_values` is that same version in
 * full, so an export can tell the app which values changed here.
 */
final class CreateAppImportLinksTable extends AbstractMigration
{
    public function change(): void
    {
        $this->table('app_import_links', ['id' => 'id', 'signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('entity', 'string', ['limit' => 40])
            ->addColumn('app_uuid', 'string', ['limit' => 64])
            ->addColumn('record_id', 'integer', ['signed' => false])
            ->addColumn('row_hash', 'string', ['limit' => 40])
            ->addColumn('row_values', 'text', ['null' => true, 'limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_MEDIUM])
            ->addColumn('imported_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['account_id', 'entity', 'app_uuid'], ['unique' => true])
            ->create();
    }
}
