<?php

declare(strict_types=1);

namespace DivingOS\Services\Maps;

/** Default provider — free, no API key, no account signup required. */
final class OpenStreetMapProvider implements MapProviderInterface
{
    public function tileUrlTemplate(): string
    {
        return 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
    }

    public function attribution(): string
    {
        return '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
    }

    public function maxZoom(): int
    {
        return 19;
    }
}
