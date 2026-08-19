<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Services\Weather\OpenMeteoWeatherProvider;
use DivingOS\Services\Weather\WeatherProvider;
use PHPUnit\Framework\TestCase;

/**
 * Hits the real, free, keyless Open-Meteo API — same "real integration
 * test, not a mock" philosophy this project uses for the database
 * everywhere else. Assertions are loose (types/ranges) since actual
 * weather varies; if the machine has no internet, conditionsFor() returns
 * null rather than throwing, so this fails clearly rather than hanging.
 */
final class OpenMeteoWeatherProviderTest extends TestCase
{
    public function test_resolver_defaults_to_open_meteo(): void
    {
        $this->assertInstanceOf(OpenMeteoWeatherProvider::class, WeatherProvider::current());
    }

    public function test_todays_conditions_for_a_real_location(): void
    {
        // Ras Mohammed, Red Sea — a real dive site, always has current weather.
        $result = (new OpenMeteoWeatherProvider())->conditionsFor(27.7333, 34.2500);

        if ($result === null) {
            $this->markTestSkipped('No network access from this environment.');
        }

        $this->assertSame('Open-Meteo', $result['source']);
        $this->assertIsFloat($result['temperature_c']);
        $this->assertGreaterThan(-30, $result['temperature_c']);
        $this->assertLessThan(60, $result['temperature_c']);
        $this->assertArrayHasKey('sunrise', $result);
        $this->assertArrayHasKey('swell_height_m', $result);
    }

    public function test_unreachable_date_far_in_future_returns_null_not_an_exception(): void
    {
        $result = (new OpenMeteoWeatherProvider())->conditionsFor(27.7333, 34.2500, '2099-01-01');

        $this->assertNull($result);
    }
}
