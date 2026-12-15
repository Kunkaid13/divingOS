<?php
/**
 * Plugin Name:       divingOS
 * Plugin URI:        https://github.com/Kunkaid13/divingOS
 * Description:       The divingOS scuba platform (dive log, sites, maps, trips, gear, species, journal, certifications, goals, social) running inside WordPress. WordPress users are divingOS users; the app is served under /app/ (configurable in Settings → divingOS).
 * Version:           0.3.5
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            divingOS
 * License:           Proprietary
 * Text Domain:       divingos
 */

defined('ABSPATH') || exit;

define('DIVINGOS_VERSION', '0.3.5');
define('DIVINGOS_PLUGIN_FILE', __FILE__);
define('DIVINGOS_PLUGIN_DIR', __DIR__);

if (version_compare(PHP_VERSION, '8.0', '<') || !is_file(__DIR__ . '/vendor/autoload.php')) {
    add_action('admin_notices', static function (): void {
        $msg = version_compare(PHP_VERSION, '8.0', '<')
            ? 'divingOS requires PHP 8.0 or newer (this server runs ' . PHP_VERSION . ').'
            : 'divingOS is missing its dependencies. Run <code>composer install --no-dev</code> in the plugin folder.';
        echo '<div class="notice notice-error"><p>' . wp_kses_post($msg) . '</p></div>';
    });

    return;
}

require __DIR__ . '/vendor/autoload.php';

register_activation_hook(__FILE__, [\DivingOS\WordPress\Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [\DivingOS\WordPress\Plugin::class, 'deactivate']);

\DivingOS\WordPress\Plugin::boot();
