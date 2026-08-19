<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Conditions\ConditionsService;
use PHPUnit\Framework\TestCase;

final class ConditionsServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        // Clean up whatever this test's location cached (same key derivation as ConditionsService::cacheKey()).
        foreach (['2026-01-01', date('Y-m-d')] as $date) {
            $key = md5('weather:27.73:34.25:' . $date);
            Connection::pdo()->prepare('DELETE FROM conditions_cache WHERE cache_key = ?')->execute([$key]);
        }
    }

    public function test_for_location_bundles_weather_tides_and_moon_phase(): void
    {
        $bundle = ConditionsService::forLocation(27.7333, 34.2500);

        $this->assertArrayHasKey('weather', $bundle);
        $this->assertArrayHasKey('tides', $bundle);
        $this->assertArrayHasKey('moon_phase', $bundle);
        $this->assertArrayHasKey('phase', $bundle['moon_phase']);

        // No tide provider configured by default — always a typed "unavailable" result, never a crash.
        $this->assertFalse($bundle['tides']['available']);
    }

    public function test_weather_is_cached_after_first_call(): void
    {
        $lat = 27.7333;
        $lon = 34.2500;

        $first = ConditionsService::weather($lat, $lon);
        if ($first === null) {
            $this->markTestSkipped('No network access from this environment.');
        }

        // A direct cache lookup (bypassing the provider entirely) should now hit.
        $stmt = Connection::pdo()->prepare('SELECT COUNT(*) FROM conditions_cache WHERE expires_at > NOW()');
        $stmt->execute();
        $this->assertGreaterThan(0, (int) $stmt->fetchColumn());

        // Second call returns the same data without erroring (cached path).
        // assertEquals not assertSame — the cached copy round-trips through
        // JSON, and a whole-number float (e.g. 9.0) can come back as a PHP
        // int (9); an expected JSON quirk, not a caching bug.
        $second = ConditionsService::weather($lat, $lon);
        $this->assertEquals($first, $second);
    }

    public function test_moon_phase_matches_the_existing_moon_phase_helper(): void
    {
        $bundle = ConditionsService::forLocation(27.7333, 34.2500, '2026-01-01');
        $expected = \DivingOS\Core\Support\MoonPhase::forDate(new \DateTimeImmutable('2026-01-01'));

        $this->assertSame($expected, $bundle['moon_phase']);
    }
}
