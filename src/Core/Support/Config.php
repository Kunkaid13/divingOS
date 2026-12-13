<?php

declare(strict_types=1);

namespace DivingOS\Core\Support;

/**
 * Tiny static config repository. Loads every file in config/*.php (each
 * returning an array) keyed by filename, and exposes dot-notation access,
 * e.g. Config::get('app.name') reads config/app.php['name'].
 */
final class Config
{
    private static array $items = [];
    private static bool $loaded = false;

    public static function load(string $configDir): void
    {
        if (self::$loaded) {
            return;
        }

        foreach (glob(rtrim($configDir, '/\\') . '/*.php') as $file) {
            $key = basename($file, '.php');
            self::$items[$key] = require $file;
        }

        self::$loaded = true;
    }

    /**
     * Runtime override (dot-notation), used when the app is hosted inside
     * another platform (e.g. the WordPress plugin) that supplies its own
     * URLs/DB credentials/paths instead of a .env file.
     */
    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $value = self::$items;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}
