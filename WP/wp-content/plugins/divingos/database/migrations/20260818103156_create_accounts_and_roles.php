<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateAccountsAndRoles extends AbstractMigration
{
    public function change(): void
    {
        $roles = $this->table('roles', ['id' => 'id', 'signed' => false]);
        $roles
            ->addColumn('key', 'string', ['limit' => 50])
            ->addColumn('name', 'string', ['limit' => 100])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['key'], ['unique' => true])
            ->create();

        $accounts = $this->table('accounts', ['id' => 'id', 'signed' => false]);
        $accounts
            ->addColumn('name', 'string', ['limit' => 150])
            ->addColumn('type', 'enum', [
                'values' => ['individual', 'instructor', 'club', 'dive_centre', 'organisation'],
                'default' => 'individual',
            ])
            ->addColumn('owner_user_id', 'integer', ['signed' => false])
            ->addColumn('status', 'enum', ['values' => ['active', 'suspended'], 'default' => 'active'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('owner_user_id', 'users', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE'])
            ->create();

        $accountUser = $this->table('account_user', ['id' => 'id', 'signed' => false]);
        $accountUser
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('role_id', 'integer', ['signed' => false])
            ->addColumn('status', 'enum', ['values' => ['active', 'invited', 'removed'], 'default' => 'active'])
            ->addColumn('joined_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('role_id', 'roles', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE'])
            ->addIndex(['account_id', 'user_id'], ['unique' => true])
            ->create();
    }
}
