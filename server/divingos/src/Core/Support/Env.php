<?php

declare(strict_types=1);

namespace DivingOS\Core\Support;

/**
 * Thin helper over $_ENV / getenv() populated by vlucas/phpdotenv in the
 * bootstrap. Centralised so config/*.php files don't each re-implement
 * boolean/default parsing.
 */
final class Env
{
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? getenv($key);

        if ($value === false || $value === null) {
            return $default;
        }

        return match (strtolower((string) $value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => $value,
        };
    }
}
