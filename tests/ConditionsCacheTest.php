<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Conditions\ConditionsCache;
use PHPUnit\Framework\TestCase;

final class ConditionsCacheTest extends TestCase
{
    private array $keys = [];

    protected function tearDown(): void
    {
        foreach ($this->keys as $key) {
            Connection::pdo()->prepare('DELETE FROM conditions_cache WHERE cache_key = ?')->execute([$key]);
        }
    }

    public function test_put_then_get_round_trips(): void
    {
        $key = 'test_' . bin2hex(random_bytes(6));
        $this->keys[] = $key;

        ConditionsCache::put($key, 'weather', ['temperature_c' => 28.5, 'source' => 'Test'], 3600);

        $cached = ConditionsCache::get($key);
        $this->assertNotNull($cached);
        $this->assertSame(28.5, $cached['temperature_c']);
    }

    public function test_expired_entry_is_not_returned(): void
    {
        $key = 'test_' . bin2hex(random_bytes(6));
        $this->keys[] = $key;

        // A negative TTL puts expires_at in the past immediately.
        ConditionsCache::put($key, 'weather', ['temperature_c' => 1.0], -10);

        $this->assertNull(ConditionsCache::get($key));
    }

    public function test_missing_key_returns_null(): void
    {
        $this->assertNull(ConditionsCache::get('nonexistent_' . bin2hex(random_bytes(6))));
    }

    public function test_put_upserts_on_same_key(): void
    {
        $key = 'test_' . bin2hex(random_bytes(6));
        $this->keys[] = $key;

        ConditionsCache::put($key, 'weather', ['temperature_c' => 10.0], 3600);
        ConditionsCache::put($key, 'weather', ['temperature_c' => 20.0], 3600);

        // assertEquals not assertSame — JSON round-tripping a whole-number
        // float (20.0) can come back as a PHP int (20); that's an expected
        // JSON quirk, not a cache bug.
        $cached = ConditionsCache::get($key);
        $this->assertEquals(20.0, $cached['temperature_c']);
    }
}
