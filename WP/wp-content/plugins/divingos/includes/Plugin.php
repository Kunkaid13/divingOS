<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

/**
 * Hook wiring. Everything under home_url('/{base}/') (default "app") is
 * handed to the divingOS router; every other URL stays normal WordPress.
 */
final class Plugin
{
    public const OPTION_BASE = 'divingos_base';
    public const QUERY_VAR = 'divingos';

    public static function boot(): void
    {
        add_action('plugins_loaded', [Environment::class, 'configure'], 1);
        add_action('init', [self::class, 'registerRewrite']);
        add_filter('query_vars', static function (array $vars): array {
            $vars[] = self::QUERY_VAR;

            return $vars;
        });
        add_action('template_redirect', [App::class, 'maybeHandle'], 0);
        add_action('wp_enqueue_scripts', [self::class, 'registerAssets'], 5);
        add_action('deleted_user', [UserBridge::class, 'onWpUserDeleted']);
        // Members (no back-end role) land in the app after logging in, not on wp-admin/profile.php.
        add_filter('login_redirect', static function ($redirect, $requested, $user) {
            if ($requested === '' && $user instanceof \WP_User && !user_can($user, 'edit_posts')) {
                return divingos_url('dashboard');
            }

            return $redirect;
        }, 10, 3);

        // After a code update, create any new tables before the app handles a request.
        add_action('init', [Migrator::class, 'maybeAutoRun'], 1);

        // Update checks also run from WP-Cron, so this isn't admin-only.
        Updater::boot();

        if (is_admin()) {
            Admin::boot();
            ModulesAdmin::boot();
        }
    }

    public static function base(): string
    {
        $base = trim((string) get_option(self::OPTION_BASE, 'app'), '/');

        return $base !== '' ? $base : 'app';
    }

    public static function registerRewrite(): void
    {
        $base = preg_quote(self::base(), '#');
        add_rewrite_rule('^' . $base . '(?:/.*)?/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top');
    }

    /**
     * Registered on every front-end page so a divingOS-aware theme can reuse
     * the app's design system and nav script site-wide; only enqueued
     * automatically on app pages (see App::enqueueAssets()).
     */
    public static function registerAssets(): void
    {
        wp_register_style(
            'divingos-fonts',
            'https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&family=Caveat:wght@600&display=swap',
            [],
            null
        );
        wp_register_style('divingos-base', self::assetUrl('css/base.css'), ['divingos-fonts'], self::assetVersion('css/base.css'));
        wp_register_script('divingos-app', self::assetUrl('js/app.js'), [], self::assetVersion('js/app.js'), true);
    }

    public static function assetUrl(string $path): string
    {
        return plugins_url('assets/' . ltrim($path, '/'), DIVINGOS_PLUGIN_FILE);
    }

    public static function assetVersion(string $path): string
    {
        $mtime = @filemtime(DIVINGOS_PLUGIN_DIR . '/assets/' . ltrim($path, '/'));

        return $mtime !== false ? (string) $mtime : DIVINGOS_VERSION;
    }

    public static function activate(): void
    {
        Environment::configure();
        Environment::ensureStorage();

        // The app's URLs need pretty permalinks (/app/dives/12).
        if (get_option('permalink_structure') === '') {
            update_option('permalink_structure', '/%postname%/');
        }
        // Reload $wp_rewrite from the option so the flush below regenerates
        // rules for the current structure, not whatever was loaded at boot.
        global $wp_rewrite;
        $wp_rewrite->init();

        $result = Migrator::run();
        if (!$result['ok']) {
            // Activation still succeeds — the admin page shows the error and
            // offers a retry, rather than leaving the plugin un-activatable.
            update_option('divingos_last_migration_error', $result['output'], false);
        }

        self::registerRewrite();
        // Hard flush writes the .htaccess block (needed when coming from plain
        // permalinks), but this request's taxonomies were registered under the
        // old structure, so its rule set is incomplete — drop it and let the
        // next request regenerate everything cleanly.
        flush_rewrite_rules();
        delete_option('rewrite_rules');
    }

    public static function deactivate(): void
    {
        delete_option('rewrite_rules');
    }
}
