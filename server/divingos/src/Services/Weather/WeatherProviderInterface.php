<?php

declare(strict_types=1);

namespace DivingOS\Services\Weather;

/**
 * Abstraction over the weather data provider (brief §17: "service-based
 * integrations rather than hard-coded external APIs", "the provider layer
 * must be replaceable"). Same shape as Services\Maps\MapProviderInterface —
 * swapping to a paid provider later is a new class + a config change.
 */
interface WeatherProviderInterface
{
    /**
     * Conditions at a location, for today (when $date is null) or a given
     * date (used for a future trip's forecast). Must never throw — a
     * network failure or a date outside the provider's forecast horizon
     * returns null so calling code can show "not available" rather than
     * break the page.
     *
     * @return array{temperature_c: ?float, wind_speed_kmh: ?float, wind_direction_deg: ?float, visibility_km: ?float, swell_height_m: ?float, swell_period_s: ?float, sunrise: ?string, sunset: ?string, as_of: string, source: string}|null
     */
    public function conditionsFor(float $latitude, float $longitude, ?string $date = null): ?array;
}
