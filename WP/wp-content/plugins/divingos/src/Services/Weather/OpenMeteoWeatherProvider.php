<?php

declare(strict_types=1);

namespace DivingOS\Services\Weather;

/**
 * Default provider — Open-Meteo (https://open-meteo.com), free, no API key,
 * no account signup required. Same "free/keyless default" reasoning as
 * OpenStreetMap for Maps. Combines its general forecast endpoint (temp/
 * wind/visibility/sunrise/sunset) with its Marine endpoint (swell) — two
 * calls, both public, both free.
 */
final class OpenMeteoWeatherProvider implements WeatherProviderInterface
{
    private const FORECAST_URL = 'https://api.open-meteo.com/v1/forecast';
    private const MARINE_URL = 'https://marine-api.open-meteo.com/v1/marine';
    private const TIMEOUT_SECONDS = 5;

    public function conditionsFor(float $latitude, float $longitude, ?string $date = null): ?array
    {
        $isToday = $date === null || $date === date('Y-m-d');

        $forecast = $isToday
            ? self::fetchTodayForecast($latitude, $longitude)
            : self::fetchDatedForecast($latitude, $longitude, $date);

        if ($forecast === null) {
            return null;
        }

        $marine = $isToday
            ? self::fetchTodayMarine($latitude, $longitude)
            : self::fetchDatedMarine($latitude, $longitude, $date);

        return array_merge($forecast, $marine ?? ['swell_height_m' => null, 'swell_period_s' => null], [
            'as_of' => $date ?? date('Y-m-d'),
            'source' => 'Open-Meteo',
        ]);
    }

    private static function fetchTodayForecast(float $lat, float $lon): ?array
    {
        $data = self::get(self::FORECAST_URL, [
            'latitude' => $lat,
            'longitude' => $lon,
            'current' => 'temperature_2m,wind_speed_10m,wind_direction_10m,visibility',
            'daily' => 'sunrise,sunset',
            'forecast_days' => 1,
            'timezone' => 'auto',
        ]);
        if ($data === null || !isset($data['current'])) {
            return null;
        }

        $current = $data['current'];
        $daily = $data['daily'] ?? [];

        return [
            'temperature_c' => $current['temperature_2m'] ?? null,
            'wind_speed_kmh' => $current['wind_speed_10m'] ?? null,
            'wind_direction_deg' => $current['wind_direction_10m'] ?? null,
            'visibility_km' => isset($current['visibility']) ? round($current['visibility'] / 1000, 1) : null,
            'sunrise' => $daily['sunrise'][0] ?? null,
            'sunset' => $daily['sunset'][0] ?? null,
        ];
    }

    private static function fetchDatedForecast(float $lat, float $lon, string $date): ?array
    {
        $data = self::get(self::FORECAST_URL, [
            'latitude' => $lat,
            'longitude' => $lon,
            'daily' => 'temperature_2m_mean,wind_speed_10m_max,wind_direction_10m_dominant,sunrise,sunset',
            'start_date' => $date,
            'end_date' => $date,
            'timezone' => 'auto',
        ]);
        if ($data === null || empty($data['daily']['time'])) {
            return null;
        }

        $daily = $data['daily'];

        return [
            'temperature_c' => $daily['temperature_2m_mean'][0] ?? null,
            'wind_speed_kmh' => $daily['wind_speed_10m_max'][0] ?? null,
            'wind_direction_deg' => $daily['wind_direction_10m_dominant'][0] ?? null,
            'visibility_km' => null, // not available as a daily aggregate
            'sunrise' => $daily['sunrise'][0] ?? null,
            'sunset' => $daily['sunset'][0] ?? null,
        ];
    }

    private static function fetchTodayMarine(float $lat, float $lon): ?array
    {
        $data = self::get(self::MARINE_URL, [
            'latitude' => $lat,
            'longitude' => $lon,
            'current' => 'wave_height,wave_period',
            'timezone' => 'auto',
        ]);
        if ($data === null || !isset($data['current'])) {
            return null;
        }

        return [
            'swell_height_m' => $data['current']['wave_height'] ?? null,
            'swell_period_s' => $data['current']['wave_period'] ?? null,
        ];
    }

    private static function fetchDatedMarine(float $lat, float $lon, string $date): ?array
    {
        $data = self::get(self::MARINE_URL, [
            'latitude' => $lat,
            'longitude' => $lon,
            'daily' => 'wave_height_max,wave_period_max',
            'start_date' => $date,
            'end_date' => $date,
            'timezone' => 'auto',
        ]);
        if ($data === null || empty($data['daily']['time'])) {
            return null;
        }

        return [
            'swell_height_m' => $data['daily']['wave_height_max'][0] ?? null,
            'swell_period_s' => $data['daily']['wave_period_max'][0] ?? null,
        ];
    }

    /** @param array<string, mixed> $query */
    private static function get(string $url, array $query): ?array
    {
        $handle = curl_init($url . '?' . http_build_query($query));
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_FAILONERROR => true,
        ]);
        $response = curl_exec($handle);
        $failed = curl_errno($handle) !== 0;
        curl_close($handle);

        if ($failed || !is_string($response)) {
            return null;
        }

        $decoded = json_decode($response, true);

        return is_array($decoded) ? $decoded : null;
    }
}
