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

if (!function_exists('storage_path')) {
    /**
     * Absolute path under the writable storage root (storage/ by default;
     * overridable via app.storage_path, e.g. wp-content/uploads/divingos).
     */
    function storage_path(string $path = ''): string
    {
        $base = rtrim((string) (Config::get('app.storage_path') ?: dirname(__DIR__, 3) . '/storage'), '/\\');

        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('icon')) {
    /**
     * Inline line icon (24px grid, stroke = currentColor) so icons inherit
     * the surrounding text colour and need no icon font or extra request.
     */
    function icon(string $name, string $class = ''): string
    {
        static $paths = [
            'dive' => '<circle cx="17" cy="5" r="2"/><path d="M3 13l5-2 4 2 5-4 4 1"/><path d="M8 11l1 5 4 2"/><path d="M3 19c2 1 4 1 6 0s4-1 6 0 4 1 6 0"/>',
            'mask' => '<path d="M3 9a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3v3a4 4 0 0 1-4 4h-1.5a2 2 0 0 1-1.8-1.1L12.5 13h-1l-1.2 1.9A2 2 0 0 1 8.5 16H7a4 4 0 0 1-4-4z"/>',
            'gauge' => '<path d="M4 18a9 9 0 1 1 16 0"/><path d="M12 14l4-5"/><circle cx="12" cy="14" r="1.5"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'pin' => '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
            'map' => '<path d="M9 4L3 6v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14M15 6v14"/>',
            'fish' => '<path d="M3 12c3-5 9-6 13-3l5-3v12l-5-3c-4 3-10 2-13-3z"/><circle cx="8" cy="11" r="1"/>',
            'plane' => '<path d="M2 16l20-8-3 3 3 6-4-1-3-4-6 3 1 4-2 1-2-4z"/>',
            'book' => '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 19V5M9 7h6"/>',
            'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
            'gear' => '<path d="M7 3h10l2 6-7 12L5 9z"/><path d="M5 9h14M12 3v18"/>',
            'tool' => '<path d="M14 6a4 4 0 0 0 5 5l-9 9a2 2 0 0 1-3-3l9-9a4 4 0 0 0-2-2z"/>',
            'award' => '<circle cx="12" cy="9" r="6"/><path d="M8.5 14L7 22l5-3 5 3-1.5-8"/>',
            'target' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
            'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20a7 7 0 0 1 14 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M22 20a7 7 0 0 0-4-6.3"/>',
            'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'feed' => '<path d="M4 5h16v11H8l-4 4z"/><path d="M8 9h8M8 12h5"/>',
            'camera' => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
            'star' => '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/>',
            'list' => '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
            'upload' => '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v4h16v-4"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
            'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
            'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
            'filter' => '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
            'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
            'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
            'heart' => '<path d="M12 20s-8-4.6-8-10.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 8 2.5C20 15.4 12 20 12 20z"/>',
            'comment' => '<path d="M4 5h16v11H9l-5 4z"/>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
            'wave' => '<path d="M2 9c2.5-2 5-2 7.5 0s5 2 7.5 0 3.5-1.5 5-1"/><path d="M2 15c2.5-2 5-2 7.5 0s5 2 7.5 0 3.5-1.5 5-1"/>',
            'check' => '<path d="M5 12l5 5L20 7"/>',
            'arrow-right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
            'compass' => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5z"/>',
            'thermo' => '<path d="M10 14V5a2 2 0 0 1 4 0v9a4 4 0 1 1-4 0z"/>',
        ];

        $body = $paths[$name] ?? $paths['wave'];

        return '<svg class="icon' . ($class !== '' ? ' ' . e($class) : '') . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
    }
}

if (!function_exists('brand_mark')) {
    /** The divingOS logo mark: a pair of fins meeting in a V, violet to cyan. */
    function brand_mark(): string
    {
        return '<svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false">'
            . '<defs><linearGradient id="bmGrad" x1="0" y1="0" x2="1" y2="1">'
            . '<stop offset="0" stop-color="#6fd6ff"/><stop offset=".55" stop-color="#7d6cff"/><stop offset="1" stop-color="#b07cff"/>'
            . '</linearGradient></defs>'
            . '<path fill="url(#bmGrad)" d="M3 6c5 1 9.5 4.5 12.5 10L20 25l4.5-9C27.5 10.5 32 7 37 6c-2.8 4.2-5 9-6.8 14.6L26 34h-12L9.8 20.6C8 15 5.8 10.2 3 6z"/>'
            . '<path fill="#050a26" opacity=".55" d="M9 10.5c2.6 1.6 4.6 4 6 7.2l5 10.3 5-10.3c1.4-3.2 3.4-5.6 6-7.2-1.6 3-2.9 6.3-4 9.9L23.6 30h-7.2L13 20.4c-1.1-3.6-2.4-6.9-4-9.9z"/>'
            . '</svg>';
    }
}

if (!function_exists('scene_class')) {
    /**
     * One of the CSS-drawn ocean backdrops (reef, blue water, kelp, wreck,
     * sand) for a card that has no photo of its own. Stable per seed, so the
     * same dive/trip always gets the same backdrop.
     */
    function scene_class(int|string $seed): string
    {
        $scenes = ['scene-reef', 'scene-blue', 'scene-kelp', 'scene-wreck', 'scene-sand'];

        return $scenes[abs(crc32((string) $seed)) % count($scenes)];
    }
}

if (!function_exists('initials')) {
    /** Up to two initials for an avatar badge ("Kaid Atherion" → "KA"). */
    function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $letters = '';
        foreach (array_slice(array_filter($parts), 0, 2) as $part) {
            $letters .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $letters !== '' ? $letters : '?';
    }
}

if (!function_exists('module_on')) {
    /**
     * Whether a module is switched on for the current visitor — used by views
     * to hide links/sections of modules an admin has turned off. Routes are
     * still gated separately by RequireModule; this only tidies the UI.
     */
    function module_on(string $key): bool
    {
        static $cache = [];
        $accountId = \DivingOS\Core\Http\CurrentRequest::accountId();
        $cacheKey = $key . '|' . ($accountId ?? 0);
        if (!array_key_exists($cacheKey, $cache)) {
            try {
                $cache[$cacheKey] = $accountId !== null
                    ? \DivingOS\Core\Modules\ModuleRegistry::isEnabledForAccount($key, $accountId)
                    : \DivingOS\Core\Modules\ModuleRegistry::isActive($key);
            } catch (\Throwable) {
                $cache[$cacheKey] = true; // no database yet: don't hide anything
            }
        }

        return $cache[$cacheKey];
    }
}

if (!function_exists('module_link')) {
    /** A link to another module's page, or just the escaped text when that module is off. */
    function module_link(string $module, string $path, string $label, string $attrs = ''): string
    {
        if (!module_on($module)) {
            return e($label);
        }

        return '<a href="' . e(app_url($path)) . '"' . ($attrs !== '' ? ' ' . $attrs : '') . '>' . e($label) . '</a>';
    }
}

if (!function_exists('nav_modules')) {
    /** Which module each nav URL segment belongs to. */
    function nav_modules(): array
    {
        return [
            'dives' => 'dive.logging', 'dives/import' => 'dive.logging', 'app-import' => 'dive.logging', 'dive-sites' => 'dive.sites', 'maps' => 'maps',
            'trips' => 'trip.planning', 'species' => 'species.tracking', 'bucket-list' => 'bucket.list',
            'equipment' => 'equipment.inventory', 'maintenance' => 'equipment.maintenance',
            'journal' => 'journal', 'media' => 'media.storage', 'certifications' => 'certifications',
            'goals' => 'goals', 'statistics' => 'statistics', 'feed' => 'social.feed', 'friends' => 'social.friends',
        ];
    }
}

if (!function_exists('filter_nav_groups')) {
    /** Drops links to switched-off modules, then any group left empty. */
    function filter_nav_groups(array $groups): array
    {
        $map = nav_modules();
        foreach ($groups as $label => $links) {
            $groups[$label] = array_filter(
                $links,
                static fn ($path) => !isset($map[$path]) || module_on($map[$path]),
                ARRAY_FILTER_USE_KEY
            );
            if ($groups[$label] === []) {
                unset($groups[$label]);
            }
        }

        return $groups;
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
        // app.asset_url / app.asset_path let a host platform (the WordPress
        // plugin) serve assets from somewhere other than public/assets.
        $baseUrl = Config::get('app.asset_url');
        $url = $baseUrl ? rtrim((string) $baseUrl, '/') . '/' . $relative : app_url('assets/' . $relative);

        $basePath = Config::get('app.asset_path') ?: dirname(__DIR__, 3) . '/public/assets';
        $fullPath = rtrim((string) $basePath, '/\\') . '/' . $relative;
        $mtime = @filemtime($fullPath);

        return $mtime !== false ? $url . '?v=' . $mtime : $url;
    }
}
