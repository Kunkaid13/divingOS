<?php

declare(strict_types=1);

namespace DivingOS\Services\Maps;

use DivingOS\Core\Support\Config;

final class MapProvider
{
    public static function current(): MapProviderInterface
    {
        return match (Config::get('services.maps.provider', 'openstreetmap')) {
            default => new OpenStreetMapProvider(),
        };
    }
}
