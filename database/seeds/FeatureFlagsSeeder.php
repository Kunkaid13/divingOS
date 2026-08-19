<?php
declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * Starter flags from brief §20, all off by default until a Stage actually
 * builds the thing they gate.
 */
final class FeatureFlagsSeeder extends AbstractSeed
{
    public function run(): void
    {
        $flags = [
            ['key' => 'ANDROID_IMPORT', 'description' => 'Allow importing dive data from the Android app.'],
            ['key' => 'NEW_DIVE_EDITOR', 'description' => 'Pilot the revised dive log editor.'],
            ['key' => 'ADVANCED_ANALYTICS', 'description' => 'Enable advanced statistics/analytics views.'],
            ['key' => 'NEW_MAP_PROVIDER', 'description' => 'Switch the maps module to a new provider.'],
        ];

        $toInsert = [];
        foreach ($flags as $flag) {
            $existing = $this->fetchRow(
                "SELECT id FROM feature_flags WHERE `key` = '{$flag['key']}'"
            );
            if (!$existing) {
                $toInsert[] = $flag + ['enabled_global' => 0, 'rollout_percentage' => 0];
            }
        }

        if ($toInsert !== []) {
            $this->table('feature_flags')->insert($toInsert)->saveData();
        }
    }
}
