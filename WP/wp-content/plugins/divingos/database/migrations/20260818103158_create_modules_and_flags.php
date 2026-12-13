<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateModulesAndFlags extends AbstractMigration
{
    public function change(): void
    {
        $modules = $this->table('modules', ['id' => 'id', 'signed' => false]);
        $modules
            ->addColumn('key', 'string', ['limit' => 60])
            ->addColumn('name', 'string', ['limit' => 100])
            ->addColumn('version', 'string', ['limit' => 20])
            ->addColumn('status', 'enum', ['values' => ['planned', 'active', 'disabled'], 'default' => 'planned'])
            ->addColumn('dependencies', 'json', ['null' => true])
            ->addColumn('config', 'json', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['key'], ['unique' => true])
            ->create();

        $entitlements = $this->table('module_entitlements', ['id' => 'id', 'signed' => false]);
        $entitlements
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('module_key', 'string', ['limit' => 60])
            ->addColumn('enabled', 'boolean', ['default' => true])
            ->addColumn('source', 'enum', ['values' => ['default', 'manual'], 'default' => 'default'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['account_id', 'module_key'], ['unique' => true])
            ->create();

        $flags = $this->table('feature_flags', ['id' => 'id', 'signed' => false]);
        $flags
            ->addColumn('key', 'string', ['limit' => 60])
            ->addColumn('description', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('enabled_global', 'boolean', ['default' => false])
            ->addColumn('rollout_percentage', 'integer', ['limit' => 3, 'default' => 0])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['key'], ['unique' => true])
            ->create();

        $overrides = $this->table('feature_flag_overrides', ['id' => 'id', 'signed' => false]);
        $overrides
            ->addColumn('flag_id', 'integer', ['signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('enabled', 'boolean', ['default' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('flag_id', 'feature_flags', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();
    }
}
