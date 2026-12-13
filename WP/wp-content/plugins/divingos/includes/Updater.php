<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

/**
 * Checks the divingOS GitHub repository for new releases and feeds them into
 * WordPress's normal update screens (Dashboard → Updates, Plugins, Themes).
 *
 * A release is a GitHub Release tagged vX.Y.Z with two assets attached:
 * divingos-plugin.zip and divingos-theme.zip (built by tools/release.php).
 *
 * The repository is private, so wp-config.php needs a read-only token:
 *   define('DIVINGOS_GITHUB_TOKEN', 'github_pat_...');
 * Optional: define('DIVINGOS_GITHUB_REPO', 'owner/repo');
 */
final class Updater
{
    public const DEFAULT_REPO = 'Kunkaid13/divingOS';
    private const CACHE = 'divingos_github_release';
    private const CACHE_ERROR = 'divingos_github_release_error';
    private const PLUGIN_ASSET = 'divingos-plugin.zip';
    private const THEME_ASSET = 'divingos-theme.zip';
    private const THEME_SLUG = 'divingos';

    public static function boot(): void
    {
        add_filter('pre_set_site_transient_update_plugins', [self::class, 'injectPlugin']);
        add_filter('pre_set_site_transient_update_themes', [self::class, 'injectTheme']);
        add_filter('plugins_api', [self::class, 'pluginInfo'], 10, 3);
        add_filter('upgrader_pre_download', [self::class, 'download'], 10, 3);
        add_action('upgrader_process_complete', [self::class, 'flush'], 10, 0);
        add_action('admin_post_divingos_check_updates', [self::class, 'handleCheckNow']);
    }

    public static function repo(): string
    {
        return defined('DIVINGOS_GITHUB_REPO') ? (string) DIVINGOS_GITHUB_REPO : self::DEFAULT_REPO;
    }

    public static function hasToken(): bool
    {
        return defined('DIVINGOS_GITHUB_TOKEN') && (string) DIVINGOS_GITHUB_TOKEN !== '';
    }

    /** @return array<string, string> */
    private static function headers(string $accept = 'application/vnd.github+json'): array
    {
        $headers = ['Accept' => $accept, 'User-Agent' => 'divingOS-updater', 'X-GitHub-Api-Version' => '2022-11-28'];
        if (self::hasToken()) {
            $headers['Authorization'] = 'Bearer ' . DIVINGOS_GITHUB_TOKEN;
        }

        return $headers;
    }

    /**
     * Latest published release, cached for 6 hours.
     *
     * @return array{version: string, notes: string, url: string, published: string, assets: array<string, string>}|null
     */
    public static function latest(bool $force = false): ?array
    {
        if (!$force) {
            $cached = get_site_transient(self::CACHE);
            if (is_array($cached)) {
                return $cached;
            }
            if (get_site_transient(self::CACHE_ERROR)) {
                return null; // failed recently — don't hammer GitHub on every admin page
            }
        }

        $response = wp_remote_get('https://api.github.com/repos/' . self::repo() . '/releases/latest', [
            'headers' => self::headers(),
            'timeout' => 10,
        ]);

        $error = null;
        if (is_wp_error($response)) {
            $error = $response->get_error_message();
        } else {
            $code = (int) wp_remote_retrieve_response_code($response);
            if ($code === 404) {
                $error = self::hasToken()
                    ? 'No published release found (or the token cannot read ' . self::repo() . ').'
                    : 'Repository not found. It is private, so add DIVINGOS_GITHUB_TOKEN to wp-config.php.';
            } elseif ($code === 401 || $code === 403) {
                $error = 'GitHub refused the request (HTTP ' . $code . '). Check DIVINGOS_GITHUB_TOKEN is valid and can read ' . self::repo() . '.';
            } elseif ($code !== 200) {
                $error = 'GitHub returned HTTP ' . $code . '.';
            }
        }

        if ($error !== null) {
            set_site_transient(self::CACHE_ERROR, $error, HOUR_IN_SECONDS);
            delete_site_transient(self::CACHE);

            return null;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        $assets = [];
        foreach ((array) ($body['assets'] ?? []) as $asset) {
            if (isset($asset['name'], $asset['url'])) {
                $assets[(string) $asset['name']] = (string) $asset['url'];
            }
        }

        $release = [
            'version' => ltrim((string) ($body['tag_name'] ?? ''), 'vV'),
            'notes' => (string) ($body['body'] ?? ''),
            'url' => (string) ($body['html_url'] ?? ''),
            'published' => (string) ($body['published_at'] ?? ''),
            'assets' => $assets,
        ];
        delete_site_transient(self::CACHE_ERROR);
        set_site_transient(self::CACHE, $release, 6 * HOUR_IN_SECONDS);
        update_site_option('divingos_github_checked_at', time());

        return $release;
    }

    public static function lastError(): ?string
    {
        $error = get_site_transient(self::CACHE_ERROR);

        return is_string($error) ? $error : null;
    }

    public static function flush(): void
    {
        delete_site_transient(self::CACHE);
        delete_site_transient(self::CACHE_ERROR);
    }

    public static function pluginBasename(): string
    {
        return plugin_basename(DIVINGOS_PLUGIN_FILE);
    }

    public static function installedPluginVersion(): string
    {
        return DIVINGOS_VERSION;
    }

    public static function installedThemeVersion(): ?string
    {
        $theme = wp_get_theme(self::THEME_SLUG);

        return $theme->exists() ? (string) $theme->get('Version') : null;
    }

    /** @param mixed $transient */
    public static function injectPlugin($transient)
    {
        if (!is_object($transient)) {
            return $transient;
        }
        $release = self::latest();
        if ($release === null || $release['version'] === '') {
            return $transient;
        }

        $basename = self::pluginBasename();
        $item = (object) [
            'id' => 'github.com/' . self::repo(),
            'slug' => 'divingos',
            'plugin' => $basename,
            'new_version' => $release['version'],
            'url' => $release['url'],
            'package' => $release['assets'][self::PLUGIN_ASSET] ?? '',
            'icons' => [],
            'banners' => [],
            'requires_php' => '8.0',
        ];

        if ($item->package !== '' && version_compare($release['version'], self::installedPluginVersion(), '>')) {
            $transient->response[$basename] = $item;
            unset($transient->no_update[$basename]);
        } else {
            $transient->no_update[$basename] = $item; // lets WordPress show the auto-update toggle
            unset($transient->response[$basename]);
        }

        return $transient;
    }

    /** @param mixed $transient */
    public static function injectTheme($transient)
    {
        $installed = self::installedThemeVersion();
        if (!is_object($transient) || $installed === null) {
            return $transient;
        }
        $release = self::latest();
        if ($release === null || $release['version'] === '') {
            return $transient;
        }

        $item = [
            'theme' => self::THEME_SLUG,
            'new_version' => $release['version'],
            'url' => $release['url'],
            'package' => $release['assets'][self::THEME_ASSET] ?? '',
            'requires_php' => '8.0',
        ];

        if ($item['package'] !== '' && version_compare($release['version'], $installed, '>')) {
            $transient->response[self::THEME_SLUG] = $item;
            unset($transient->no_update[self::THEME_SLUG]);
        } else {
            $transient->no_update[self::THEME_SLUG] = $item;
            unset($transient->response[self::THEME_SLUG]);
        }

        return $transient;
    }

    /** "View details" popup on the Plugins / Updates screens. */
    public static function pluginInfo($result, $action, $args)
    {
        if ($action !== 'plugin_information' || !is_object($args) || ($args->slug ?? '') !== 'divingos') {
            return $result;
        }
        $release = self::latest();
        if ($release === null) {
            return $result;
        }

        $notes = $release['notes'] !== '' ? $release['notes'] : 'No release notes.';

        return (object) [
            'name' => 'divingOS',
            'slug' => 'divingos',
            'version' => $release['version'],
            'author' => 'divingOS',
            'homepage' => $release['url'],
            'requires' => '6.0',
            'requires_php' => '8.0',
            'last_updated' => $release['published'],
            'download_link' => $release['assets'][self::PLUGIN_ASSET] ?? '',
            'sections' => [
                'changelog' => '<h4>' . esc_html($release['version']) . '</h4>' . wpautop(esc_html($notes)),
            ],
        ];
    }

    /**
     * Downloads our release assets. GitHub serves a private asset by redirecting
     * the API URL to a short-lived signed link; that link must be fetched
     * WITHOUT the token, so we resolve the redirect ourselves.
     *
     * @param mixed $reply
     * @return mixed
     */
    public static function download($reply, $package, $upgrader = null)
    {
        $prefix = 'https://api.github.com/repos/' . self::repo() . '/releases/assets/';
        if ($reply !== false || !is_string($package) || !str_starts_with($package, $prefix)) {
            return $reply;
        }

        $response = wp_remote_get($package, [
            'headers' => self::headers('application/octet-stream'),
            'redirection' => 0,
            'timeout' => 20,
        ]);
        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $location = (string) wp_remote_retrieve_header($response, 'location');
        if ($code < 300 || $code >= 400 || $location === '') {
            return new \WP_Error('divingos_download', 'Could not download the update from GitHub (HTTP ' . $code . '). Check DIVINGOS_GITHUB_TOKEN.');
        }

        if (!function_exists('download_url')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        return download_url($location, 300);
    }

    public static function handleCheckNow(): void
    {
        if (!current_user_can('update_plugins')) {
            wp_die('Not allowed.', 403);
        }
        check_admin_referer('divingos_check_updates');

        self::flush();
        self::latest(true);
        delete_site_transient('update_plugins');
        delete_site_transient('update_themes');
        wp_update_plugins();
        wp_update_themes();

        wp_safe_redirect(admin_url('options-general.php?page=divingos#updates'));
        exit;
    }
}
