<?php

declare(strict_types=1);

namespace DivingOS\Services\Tides;

/**
 * Abstraction over the tide-prediction data provider (brief §17). Unlike
 * Maps/Weather, there's no solid free/keyless global tide API to default
 * to — real tide prediction needs per-station harmonic data, which the
 * likes of WorldTides/Stormglass charge for. This interface exists so a
 * real provider can be wired in later (new class + one config line) without
 * touching any calling code — see NullTideProvider for what ships today.
 */
interface TideProviderInterface
{
    /**
     * @return array{high_tides: array<int, string>, low_tides: array<int, string>, source: string, available: bool, message: ?string}|null
     */
    public function tidesFor(float $latitude, float $longitude, string $date): ?array;
}
