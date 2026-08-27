<?php

declare(strict_types=1);

namespace DivingOS\Services\Maps;

/**
 * Abstraction over the map TILE/DATA provider (brief §8: "do not tightly
 * couple to a single map provider"). This is deliberately narrow — it
 * doesn't touch which JS library renders the map (Leaflet), only where the
 * tile imagery and attribution come from, so swapping to a paid provider
 * later (Mapbox, Google) is a new class + a config change, not a rewrite.
 */
interface MapProviderInterface
{
    /** Leaflet-style {s}/{z}/{x}/{y} tile URL template. */
    public function tileUrlTemplate(): string;

    public function attribution(): string;

    public function maxZoom(): int;
}
