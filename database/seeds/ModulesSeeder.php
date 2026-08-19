<?php
declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * Loads config/modules.php (the static manifest, brief §5) into the
 * `modules` table so the admin module list/status toggles have rows to work
 * with from Stage 1 onward, even for modules that aren't built yet.
 */
final class ModulesSeeder extends AbstractSeed
{
    public function run(): void
    {
        $manifest = require __DIR__ . '/../../config/modules.php';

        $rows = [];
        foreach ($manifest as $key => $module) {
            $existing = $this->fetchRow("SELECT id FROM modules WHERE `key` = '{$key}'");
            if ($existing) {
                continue;
            }

            $rows[] = [
                'key' => $key,
                'name' => $module['name'],
                'version' => $module['version'],
                'status' => $module['status'],
                'dependencies' => json_encode($module['dependencies']),
                'config' => json_encode([]),
            ];
        }

        if ($rows !== []) {
            $this->table('modules')->insert($rows)->saveData();
        }
    }
}
