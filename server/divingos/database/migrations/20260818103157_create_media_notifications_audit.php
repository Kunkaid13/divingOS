<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateMediaNotificationsAudit extends AbstractMigration
{
    public function change(): void
    {
        // Media metadata only (brief §14): large files live on disk/object
        // storage via Core\Media\StorageService, never in this table.
        $media = $this->table('media', ['id' => 'id', 'signed' => false]);
        $media
            ->addColumn('owner_user_id', 'integer', ['signed' => false])
            ->addColumn('account_id', 'integer', ['signed' => false])
            ->addColumn('entity_type', 'string', ['limit' => 60, 'null' => true])
            ->addColumn('entity_id', 'biginteger', ['signed' => false, 'null' => true])
            ->addColumn('disk', 'string', ['limit' => 30, 'default' => 'local'])
            ->addColumn('path', 'string', ['limit' => 500])
            ->addColumn('original_filename', 'string', ['limit' => 255])
            ->addColumn('mime_type', 'string', ['limit' => 100])
            ->addColumn('size_bytes', 'biginteger', ['signed' => false])
            ->addColumn('meta', 'json', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('owner_user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['entity_type', 'entity_id'])
            ->create();

        $notifications = $this->table('notifications', ['id' => 'id', 'signed' => false]);
        $notifications
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('type', 'string', ['limit' => 60])
            ->addColumn('payload', 'json', ['null' => true])
            ->addColumn('read_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['user_id', 'read_at'])
            ->create();

        // Append-only. Nullable account_id/user_id so system/anonymous
        // events (e.g. failed login attempts) can still be recorded.
        $auditLog = $this->table('audit_log', ['id' => 'id', 'signed' => false]);
        $auditLog
            ->addColumn('account_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('action', 'string', ['limit' => 100])
            ->addColumn('entity_type', 'string', ['limit' => 60, 'null' => true])
            ->addColumn('entity_id', 'biginteger', ['signed' => false, 'null' => true])
            ->addColumn('meta', 'json', ['null' => true])
            ->addColumn('ip_address', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['created_at'])
            ->create();
    }
}
