<?php

declare(strict_types=1);

namespace DivingOS\Services\Tides;

use DivingOS\Core\Support\Config;

final class TideProvider
{
    public static function current(): TideProviderInterface
    {
        return match (Config::get('services.tides.provider', 'null')) {
            default => new NullTideProvider(),
        };
    }
}
