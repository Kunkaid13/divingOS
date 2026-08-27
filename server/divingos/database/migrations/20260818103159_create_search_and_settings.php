<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateSearchAndSettings extends AbstractMigration
{
    public function change(): void
    {
        // Empty until later-stage modules register into it via
        // Core\Search\SearchService::index(). Stage 1 just builds the
        // foundation + a stub /api/v1/search endpoint.
        $search = $this->table('searchable_index', ['id' => 'id', 'signed' => false]);
        $search
            ->addColumn('entity_type', 'string', ['limit' => 60])
            ->addColumn('entity_id', 'biginteger', ['signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('body', 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['entity_type', 'entity_id'], ['unique' => true])
            ->addIndex(['title', 'body'], ['type' => 'fulltext'])
            ->create();

        // Generic key/value store for anything not already a column on
        // users/accounts (notification preferences, per-module prefs, etc).
        $settings = $this->table('settings', ['id' => 'id', 'signed' => false]);
        $settings
            ->addColumn('scope', 'enum', ['values' => ['user', 'account']])
            ->addColumn('scope_id', 'biginteger', ['signed' => false])
            ->addColumn('key', 'string', ['limit' => 100])
            ->addColumn('value', 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['scope', 'scope_id', 'key'], ['unique' => true])
            ->create();
    }
}
