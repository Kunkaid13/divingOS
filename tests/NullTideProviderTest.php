<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Services\Tides\NullTideProvider;
use DivingOS\Services\Tides\TideProvider;
use PHPUnit\Framework\TestCase;

final class NullTideProviderTest extends TestCase
{
    public function test_returns_a_typed_unavailable_result_not_null(): void
    {
        $result = (new NullTideProvider())->tidesFor(27.2, 33.8, '2026-08-20');

        $this->assertNotNull($result);
        $this->assertFalse($result['available']);
        $this->assertSame([], $result['high_tides']);
        $this->assertSame([], $result['low_tides']);
        $this->assertNotEmpty($result['message']);
    }

    public function test_resolver_defaults_to_null_provider(): void
    {
        $this->assertInstanceOf(NullTideProvider::class, TideProvider::current());
    }
}
