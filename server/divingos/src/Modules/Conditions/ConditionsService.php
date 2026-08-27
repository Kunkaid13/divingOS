<?php

declare(strict_types=1);

namespace DivingOS\Modules\Conditions;

use DivingOS\Core\Support\MoonPhase;
use DivingOS\Services\Tides\TideProvider;
use DivingOS\Services\Weather\WeatherProvider;

/**
 * Orchestrates Weather + Tides + Moon phase (brief §17) for a location and
 * date. Moon phase is already pure date math (Core\Support\MoonPhase, built
 * in Stage 2) — reused unchanged, no new work needed there. Weather/tide
 * calls are cached (see ConditionsCache) so viewing the same site/date
 * repeatedly doesn't repeatedly hit the external provider.
 */
final class ConditionsService
{
    private const WEATHER_TTL_SECONDS = 3600 * 3; // 3 hours — forecasts don't change fast enough to justify calling more often
    private const TIDE_TTL_SECONDS = 3600 * 3;

    /** @return array{weather: ?array, tides: ?array, moon_phase: array} */
    public static function forLocation(float $latitude, float $longitude, ?string $date = null): array
    {
        $effectiveDate = $date ?? date('Y-m-d');

        return [
            'weather' => self::weather($latitude, $longitude, $date),
            'tides' => self::tides($latitude, $longitude, $effectiveDate),
            'moon_phase' => MoonPhase::forDate(new \DateTimeImmutable($effectiveDate)),
        ];
    }

    public static function weather(float $latitude, float $longitude, ?string $date = null): ?array
    {
        $key = self::cacheKey('weather', $latitude, $longitude, $date ?? date('Y-m-d'));
        $cached = ConditionsCache::get($key);
        if ($cached !== null) {
            return $cached;
        }

        $result = WeatherProvider::current()->conditionsFor($latitude, $longitude, $date);
        if ($result !== null) {
            ConditionsCache::put($key, 'weather', $result, self::WEATHER_TTL_SECONDS);
        }

        return $result;
    }

    public static function tides(float $latitude, float $longitude, string $date): ?array
    {
        $key = self::cacheKey('tide', $latitude, $longitude, $date);
        $cached = ConditionsCache::get($key);
        if ($cached !== null) {
            return $cached;
        }

        $result = TideProvider::current()->tidesFor($latitude, $longitude, $date);
        if ($result !== null) {
            ConditionsCache::put($key, 'tide', $result, self::TIDE_TTL_SECONDS);
        }

        return $result;
    }

    private static function cacheKey(string $type, float $lat, float $lon, string $date): string
    {
        // Round coordinates to ~1km precision so nearby sites share a cache entry.
        return md5($type . ':' . round($lat, 2) . ':' . round($lon, 2) . ':' . $date);
    }
}
