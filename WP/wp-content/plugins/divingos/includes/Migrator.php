<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

use Phinx\Config\Config as PhinxConfig;
use Phinx\Migration\Manager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Runs the app's Phinx migrations + (idempotent) seeders from inside
 * WordPress — on activation, automatically when a plugin update ships new
 * migrations, or on demand from Settings → divingOS.
 */
final class Migrator
{
    public const OPTION_SCHEMA = 'divingos_schema_version';

    /** @return string[] */
    public static function migrationPaths(): array
    {
        return [
            DIVINGOS_PLUGIN_DIR . '/database/migrations',    // mirrored from the app
            DIVINGOS_PLUGIN_DIR . '/database-wp/migrations', // WordPress-only additions
        ];
    }

    /** Latest migration filename across all paths — a cheap "schema version" fingerprint. */
    public static function latestMigration(): string
    {
        $files = [];
        foreach (self::migrationPaths() as $path) {
            $files = array_merge($files, array_map('basename', glob($path . '/*.php') ?: []));
        }
        sort($files);

        return (string) end($files);
    }

    public static function isUpToDate(): bool
    {
        return get_option(self::OPTION_SCHEMA) === self::latestMigration();
    }

    /** @return array{ok: bool, output: string} */
    public static function run(): array
    {
        Environment::configure();
        $db = Environment::database();

        @set_time_limit(300);

        $config = new PhinxConfig([
            'paths' => [
                'migrations' => self::migrationPaths(),
                'seeds' => DIVINGOS_PLUGIN_DIR . '/database/seeds',
            ],
            'environments' => [
                'default_migration_table' => 'phinx_migrations',
                'default_environment' => 'wordpress',
                'wordpress' => [
                    'adapter' => 'mysql',
                    'host' => $db['host'],
                    'port' => $db['port'],
                    'name' => $db['database'],
                    'user' => $db['username'],
                    'pass' => $db['password'],
                    'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci',
                ],
            ],
            'version_order' => 'creation',
        ]);

        $output = new BufferedOutput();
        $manager = new Manager($config, new ArrayInput([]), $output);

        try {
            $manager->migrate('wordpress');
            $manager->seed('wordpress');
        } catch (\Throwable $e) {
            return ['ok' => false, 'output' => $output->fetch() . "\n" . $e->getMessage()];
        }

        update_option(self::OPTION_SCHEMA, self::latestMigration(), false);
        delete_option('divingos_last_migration_error');

        return ['ok' => true, 'output' => $output->fetch()];
    }
}
