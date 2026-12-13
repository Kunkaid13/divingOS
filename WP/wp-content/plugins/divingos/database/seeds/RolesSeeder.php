<?php
declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * Roles referenced by DivingOS\Core\Permissions\Capabilities (brief §4).
 */
final class RolesSeeder extends AbstractSeed
{
    public function run(): void
    {
        $roles = [
            ['key' => 'user', 'name' => 'User'],
            ['key' => 'account_admin', 'name' => 'Account Admin'],
            ['key' => 'staff', 'name' => 'Staff'],
            ['key' => 'instructor', 'name' => 'Instructor'],
            ['key' => 'platform_admin', 'name' => 'Platform Admin'],
            ['key' => 'support_admin', 'name' => 'Support Admin'],
        ];

        $toInsert = [];
        foreach ($roles as $role) {
            $existing = $this->fetchRow("SELECT id FROM roles WHERE `key` = '{$role['key']}'");
            if (!$existing) {
                $toInsert[] = $role;
            }
        }

        if ($toInsert !== []) {
            $this->table('roles')->insert($toInsert)->saveData();
        }
    }
}
