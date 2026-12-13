<?php

declare(strict_types=1);

namespace DivingOS\Services\Weather;

use DivingOS\Core\Support\Config;

final class WeatherProvider
{
    public static function current(): WeatherProviderInterface
    {
        return match (Config::get('services.weather.provider', 'open_meteo')) {
            default => new OpenMeteoWeatherProvider(),
        };
    }
}
