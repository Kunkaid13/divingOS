<?php

declare(strict_types=1);

namespace DivingOS\Services\Tides;

/**
 * Honest placeholder — no tide data source is configured. Returns a real,
 * typed "unavailable" result (not null) so the UI can show a clear message
 * rather than silently hiding the section, until a real provider (e.g. an
 * adapter for WorldTides/Stormglass) is configured via TIDE_PROVIDER.
 */
final class NullTideProvider implements TideProviderInterface
{
    public function tidesFor(float $latitude, float $longitude, string $date): ?array
    {
        return [
            'high_tides' => [],
            'low_tides' => [],
            'source' => 'none',
            'available' => false,
            'message' => 'Tide predictions require a configured provider — none is set up for this installation yet.',
        ];
    }
}
