<?php

declare(strict_types=1);

namespace DivingOS\Core\Support;

/**
 * Metric is the canonical storage unit everywhere (brief §18: consistent
 * data for later analytics). This converts to/from a user's
 * `measurement_system` ('metric'|'imperial') for form input and display —
 * depth in meters/feet, temperature in °C/°F, pressure in bar/psi.
 *
 * Cylinder size is deliberately NOT handled here — tank sizing (e.g. an
 * "AL80") isn't a clean linear conversion, so it's stored as entered with
 * its own unit tag instead of converted (see DiveService).
 */
final class Units
{
    private const M_PER_FT = 0.3048;
    private const BAR_PER_PSI = 0.0689476;

    public static function depthToStorage(?float $value, string $system): ?float
    {
        if ($value === null) {
            return null;
        }
        return $system === 'imperial' ? round($value * self::M_PER_FT, 1) : $value;
    }

    public static function depthToDisplay(?float $meters, string $system): ?float
    {
        if ($meters === null) {
            return null;
        }
        return $system === 'imperial' ? round($meters / self::M_PER_FT, 1) : $meters;
    }

    public static function tempToStorage(?float $value, string $system): ?float
    {
        if ($value === null) {
            return null;
        }
        return $system === 'imperial' ? round(($value - 32) * 5 / 9, 1) : $value;
    }

    public static function tempToDisplay(?float $celsius, string $system): ?float
    {
        if ($celsius === null) {
            return null;
        }
        return $system === 'imperial' ? round($celsius * 9 / 5 + 32, 1) : $celsius;
    }

    public static function pressureToStorage(?float $value, string $system): ?float
    {
        if ($value === null) {
            return null;
        }
        return $system === 'imperial' ? round($value * self::BAR_PER_PSI, 1) : $value;
    }

    public static function pressureToDisplay(?float $bar, string $system): ?float
    {
        if ($bar === null) {
            return null;
        }
        return $system === 'imperial' ? round($bar / self::BAR_PER_PSI, 1) : $bar;
    }

    public static function depthLabel(string $system): string
    {
        return $system === 'imperial' ? 'ft' : 'm';
    }

    public static function tempLabel(string $system): string
    {
        return $system === 'imperial' ? '°F' : '°C';
    }

    public static function pressureLabel(string $system): string
    {
        return $system === 'imperial' ? 'psi' : 'bar';
    }
}
