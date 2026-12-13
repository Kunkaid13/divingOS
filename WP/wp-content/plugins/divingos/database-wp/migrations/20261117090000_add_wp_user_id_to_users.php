<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * WordPress-only: links each divingOS user to the WordPress user that owns
 * it (WordPress is the identity provider when divingOS runs as a plugin).
 * Lives outside database/migrations/ so tools/sync-wp-plugin.php never
 * overwrites it.
 */
final class AddWpUserIdToUsers extends AbstractMigration
{
    public function change(): void
    {
        $this->table('users')
            ->addColumn('wp_user_id', 'biginteger', ['signed' => false, 'null' => true, 'after' => 'id'])
            ->addIndex(['wp_user_id'], ['unique' => true])
            ->update();
    }
}
