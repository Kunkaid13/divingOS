<?php

declare(strict_types=1);

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Support\Config;

if (!function_exists('e')) {
    /** HTML-escape a value for safe output in views. */
    function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('csrf_field')) {
    /** A hidden CSRF input for state-changing forms. */
    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('app_url')) {
    /** Build an absolute URL under the app base URL (config/app.php). */
    function app_url(string $path = ''): string
    {
        return Config::get('app.url') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    /**
     * URL for a file under public/assets, with a `?v=<mtime>` cache-buster
     * so editing base.css/app.js takes effect immediately instead of
     * waiting on every browser's (and any intermediary's) cache to expire.
     */
    function asset(string $path): string
    {
        $relative = ltrim($path, '/');
        $url = app_url('assets/' . $relative);

        $fullPath = dirname(__DIR__, 3) . '/public/assets/' . $relative;
        $mtime = @filemtime($fullPath);

        return $mtime !== false ? $url . '?v=' . $mtime : $url;
    }
}
