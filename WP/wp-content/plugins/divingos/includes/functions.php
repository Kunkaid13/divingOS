<?php
/**
 * Template API for themes. Guard calls with function_exists('divingos_url')
 * so a theme keeps working when the plugin is inactive.
 */

declare(strict_types=1);

use DivingOS\WordPress\App;
use DivingOS\WordPress\Environment;

if (!function_exists('divingos_url')) {
    /** URL inside the divingOS app, e.g. divingos_url('dives/create'). */
    function divingos_url(string $path = ''): string
    {
        Environment::configure();

        return app_url($path);
    }
}

if (!function_exists('divingos_is_app')) {
    /** True while rendering a divingOS app page (vs. a normal WP page/post). */
    function divingos_is_app(): bool
    {
        return App::isAppRequest();
    }
}

if (!function_exists('divingos_nav_groups')) {
    /**
     * The app's grouped navigation: label => [app path => link label].
     * Filterable so sites can hide or reorder sections.
     *
     * @return array<string, array<string, string>>
     */
    function divingos_nav_groups(): array
    {
        return filter_nav_groups(apply_filters('divingos_nav_groups', [
            'Dive' => ['dives' => 'Dive Log', 'dive-sites' => 'Dive Sites', 'maps' => 'Map', 'dives/import' => 'Import'],
            'Plan' => ['trips' => 'Trips'],
            'Explore' => ['species' => 'Species', 'bucket-list' => 'Bucket List'],
            'Gear' => ['equipment' => 'Equipment', 'maintenance' => 'Maintenance'],
            'Journal' => ['journal' => 'Journal', 'media' => 'Media'],
            'Progress' => ['certifications' => 'Certifications', 'goals' => 'Goals', 'statistics' => 'Statistics'],
            'Social' => ['feed' => 'Feed', 'friends' => 'Friends'],
        ]));
    }
}

if (!function_exists('divingos_is_platform_admin')) {
    /** Platform admins are WP administrators (they are promoted automatically on first visit). */
    function divingos_is_platform_admin(): bool
    {
        if (current_user_can('manage_options')) {
            return true;
        }
        $user = \DivingOS\Core\Http\CurrentRequest::user();

        return !empty($user['is_platform_admin']);
    }
}
