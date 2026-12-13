<?php

declare(strict_types=1);

use DivingOS\Core\Support\Env;

return [
    'name' => Env::get('APP_NAME', 'divingOS'),
    'env' => Env::get('APP_ENV', 'production'),
    'debug' => (bool) Env::get('APP_DEBUG', false),
    'url' => rtrim((string) Env::get('APP_URL', 'http://localhost'), '/'),
    'key' => Env::get('APP_KEY', ''),
    'timezone' => 'UTC',

    'jwt_secret' => Env::get('JWT_SECRET', ''),
    'jwt_ttl_minutes' => (int) Env::get('JWT_TTL_MINUTES', 120),

    'session_name' => Env::get('SESSION_NAME', 'divingos_session'),
    'session_lifetime_minutes' => (int) Env::get('SESSION_LIFETIME_MINUTES', 120),
];
