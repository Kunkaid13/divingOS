<?php

declare(strict_types=1);

use DivingOS\Core\Support\Env;

/**
 * Config for replaceable external-service providers (brief §8/§17: maps,
 * weather, tides must not lock the app to one vendor). Each service picks
 * its active provider from here, same env-driven pattern as Stage 1's
 * MAIL_DRIVER -> Core\Mail\Mailer::driver().
 */
return [
    'maps' => [
        'provider' => Env::get('MAP_PROVIDER', 'openstreetmap'),
    ],
    'weather' => [
        'provider' => Env::get('WEATHER_PROVIDER', 'open_meteo'),
    ],
    'tides' => [
        // No solid free/keyless global tide-prediction API exists (unlike
        // maps/weather) — stays a stub until a real provider is configured,
        // per the brief's own "don't lock to one vendor" + this module's
        // "swappable placeholder" plan.
        'provider' => Env::get('TIDE_PROVIDER', 'null'),
    ],
    'mail' => [
        // 'log' (default, dev) writes to storage/logs/mail.log instead of
        // sending; 'smtp' sends for real via Core\Mail\SmtpMailer — set this
        // to 'smtp' in production once a real mailbox's credentials below
        // are filled in.
        'driver' => Env::get('MAIL_DRIVER', 'log'),
        'host' => Env::get('MAIL_HOST', ''),
        'port' => (int) Env::get('MAIL_PORT', 587),
        // 'tls' | 'ssl' | '' (no encryption — don't use over the public internet)
        'encryption' => Env::get('MAIL_ENCRYPTION', 'tls'),
        'username' => Env::get('MAIL_USERNAME', ''),
        'password' => Env::get('MAIL_PASSWORD', ''),
        'from_address' => Env::get('MAIL_FROM_ADDRESS', 'noreply@localhost'),
        'from_name' => Env::get('MAIL_FROM_NAME', 'divingOS'),
    ],
];
