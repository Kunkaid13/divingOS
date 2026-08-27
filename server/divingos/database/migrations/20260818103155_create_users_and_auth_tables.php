<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateUsersAndAuthTables extends AbstractMigration
{
    public function change(): void
    {
        $users = $this->table('users', ['id' => 'id', 'signed' => false]);
        $users
            ->addColumn('email', 'string', ['limit' => 190])
            ->addColumn('password_hash', 'string', ['limit' => 255])
            ->addColumn('name', 'string', ['limit' => 150])
            ->addColumn('avatar_media_id', 'biginteger', ['signed' => false, 'null' => true])
            ->addColumn('timezone', 'string', ['limit' => 64, 'default' => 'UTC'])
            ->addColumn('measurement_system', 'enum', ['values' => ['metric', 'imperial'], 'default' => 'metric'])
            ->addColumn('currency', 'string', ['limit' => 3, 'default' => 'USD'])
            ->addColumn('locale', 'string', ['limit' => 10, 'default' => 'en'])
            ->addColumn('is_platform_admin', 'boolean', ['default' => false])
            ->addColumn('email_verified_at', 'datetime', ['null' => true])
            ->addColumn('status', 'enum', ['values' => ['active', 'suspended', 'disabled'], 'default' => 'active'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['email'], ['unique' => true])
            ->create();

        $passwordResets = $this->table('password_resets', ['id' => 'id', 'signed' => false]);
        $passwordResets
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('token_hash', 'string', ['limit' => 255])
            ->addColumn('expires_at', 'datetime')
            ->addColumn('used_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['token_hash'], ['unique' => true])
            ->create();

        $emailVerifications = $this->table('email_verifications', ['id' => 'id', 'signed' => false]);
        $emailVerifications
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('token_hash', 'string', ['limit' => 255])
            ->addColumn('expires_at', 'datetime')
            ->addColumn('used_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['token_hash'], ['unique' => true])
            ->create();
    }
}
