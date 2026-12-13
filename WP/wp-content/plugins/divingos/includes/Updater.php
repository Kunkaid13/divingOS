<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

/**
 * Pulls divingOS plugin and theme updates straight from the GitHub repository
 * and feeds them into WordPress's normal update screens (Dashboard → Updates,
 * Plugins, Themes).
 *
 * How a new version reaches live sites: raise the Version in
 * WP/wp-content/plugins/divingos/divingos.php and themes/divingos/style.css
 * (tools/release.php X.Y.Z does both), commit, push to main. Sites compare
 * those headers on the branch with what's installed; when the branch is newer
 * they download that commit and install just the plugin/theme folders from it.
 *
 * The repository is private, so wp-config.php needs a read-only token:
 *   define('DIVINGOS_GITHUB_TOKEN', 'github_pat_...');
 * Optional: DIVINGOS_GITHUB_REPO ('owner/repo'), DIVINGOS_GITHUB_BRANCH ('main').
 */
final class Updater
{
    public const DEFAULT_REPO = 'Kunkaid13/divingOS';
    public const DEFAULT_BRANCH = 'main';
    private const CACHE = 'divingos_github_head';
    private const CACHE_ERROR = 'divingos_github_head_error';
    private const THEME_SLUG = 'divingos';
    private const PLUGIN_PATH = 'WP/wp-content/plugins/divingos';
    private const THEME_PATH = 'WP/wp-content/themes/divingos';

    public static function boot(): void
    {
        add_filter('pre_set_site_transient_update_plugins', [self::class, 'injectPlugin']);
        add_filter('pre_set_site_transient_update_themes', [self::class, 'injectTheme']);
        add_filter('plugins_api', [self::class, 'pluginInfo'], 10, 3);
        add_filter('upgrader_pre_download', [self::class, 'download'], 10, 3);
        add_filter('upgrader_source_selection', [self::class, 'selectSource'], 10, 4);
        add_action('upgrader_process_complete', [self::class, 'flush'], 10, 0);
        add_action('admin_post_divingos_check_updates', [self::class, 'handleCheckNow']);
    }

    public static function repo(): string
    {
        return defined('DIVINGOS_GITHUB_REPO') ? (string) DIVINGOS_GITHUB_REPO : self::DEFAULT_REPO;
    }

    public static function branch(): string
    {
        return defined('DIVINGOS_GITHUB_BRANCH') ? (string) DIVINGOS_GITHUB_BRANCH : self::DEFAULT_BRANCH;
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

    private static function api(string $path, string $accept = 'application/vnd.github+json'): array
    {
        $response = wp_remote_get('https://api.github.com/repos/' . self::repo() . $path, [
            'headers' => self::headers($accept),
            'timeout' => 10,
        ]);
        if (is_wp_error($response)) {
            throw new \RuntimeException($response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code === 404) {
            throw new \RuntimeException(self::hasToken()
                ? 'Not found on GitHub. Check the token can read ' . self::repo() . ' and the branch "' . self::branch() . '" exists.'
                : 'Repository not found. It is private, so add DIVINGOS_GITHUB_TOKEN to wp-config.php.');
        }
        if ($code === 401 || $code === 403) {
            throw new \RuntimeException('GitHub refused the request (HTTP ' . $code . '). Check DIVINGOS_GITHUB_TOKEN is valid and can read ' . self::repo() . '.');
        }
        if ($code !== 200) {
            throw new \RuntimeException('GitHub returned HTTP ' . $code . '.');
        }

        return ['body' => (string) wp_remote_retrieve_body($response)];
    }

    private static function headerVersion(string $fileContents): string
    {
        return preg_match('/^[ \t\/*#@]*Version:\s*(\S+)/mi', $fileContents, $m) ? $m[1] : '';
    }

    /**
     * What's on the branch right now, cached for 6 hours.
     *
     * @return array{plugin_version: string, theme_version: string, sha: string, date: string, url: string, notes: string, package: string}|null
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

        try {
            $commits = json_decode(self::api('/commits?sha=' . rawurlencode(self::branch()) . '&per_page=10')['body'], true);
            if (!is_array($commits) || !isset($commits[0]['sha'])) {
                throw new \RuntimeException('No commits found on branch "' . self::branch() . '".');
            }
            $sha = (string) $commits[0]['sha'];
            $raw = 'application/vnd.github.raw+json';
            $pluginFile = self::api('/contents/' . self::PLUGIN_PATH . '/divingos.php?ref=' . $sha, $raw)['body'];
            $themeFile = self::api('/contents/' . self::THEME_PATH . '/style.css?ref=' . $sha, $raw)['body'];
        } catch (\RuntimeException $e) {
            set_site_transient(self::CACHE_ERROR, $e->getMessage(), HOUR_IN_SECONDS);
            delete_site_transient(self::CACHE);

            return null;
        }

        $notes = [];
        foreach ($commits as $commit) {
            $message = strtok((string) ($commit['commit']['message'] ?? ''), "\n");
            if ($message !== false && $message !== '') {
                $notes[] = substr((string) $commit['sha'], 0, 7) . ' ' . $message;
            }
        }

        $head = [
            'plugin_version' => self::headerVersion($pluginFile),
            'theme_version' => self::headerVersion($themeFile),
            'sha' => $sha,
            'date' => (string) ($commits[0]['commit']['committer']['date'] ?? ''),
            'url' => 'https://github.com/' . self::repo() . '/commit/' . $sha,
            'notes' => implode("\n", $notes),
            // Pinned to the commit we read the versions from.
            'package' => 'https://api.github.com/repos/' . self::repo() . '/zipball/' . $sha,
        ];
        delete_site_transient(self::CACHE_ERROR);
        set_site_transient(self::CACHE, $head, 6 * HOUR_IN_SECONDS);
        update_site_option('divingos_github_checked_at', time());

        return $head;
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

    public static function pluginUpdateAvailable(?array $head = null): bool
    {
        $head ??= self::latest();

        return $head !== null && $head['plugin_version'] !== '' && version_compare($head['plugin_version'], self::installedPluginVersion(), '>');
    }

    public static function themeUpdateAvailable(?array $head = null): bool
    {
        $head ??= self::latest();
        $installed = self::installedThemeVersion();

        return $head !== null && $installed !== null && $head['theme_version'] !== '' && version_compare($head['theme_version'], $installed, '>');
    }

    /** @param mixed $transient */
    public static function injectPlugin($transient)
    {
        if (!is_object($transient)) {
            return $transient;
        }
        $head = self::latest();
        if ($head === null || $head['plugin_version'] === '') {
            return $transient;
        }

        $basename = self::pluginBasename();
        $item = (object) [
            'id' => 'github.com/' . self::repo(),
            'slug' => 'divingos',
            'plugin' => $basename,
            'new_version' => $head['plugin_version'],
            'url' => 'https://github.com/' . self::repo(),
            'package' => $head['package'],
            'icons' => [],
            'banners' => [],
            'requires_php' => '8.0',
        ];

        if (self::pluginUpdateAvailable($head)) {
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
        if (!is_object($transient) || self::installedThemeVersion() === null) {
            return $transient;
        }
        $head = self::latest();
        if ($head === null || $head['theme_version'] === '') {
            return $transient;
        }

        $item = [
            'theme' => self::THEME_SLUG,
            'new_version' => $head['theme_version'],
            'url' => 'https://github.com/' . self::repo(),
            'package' => $head['package'],
            'requires_php' => '8.0',
        ];

        if (self::themeUpdateAvailable($head)) {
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
        $head = self::latest();
        if ($head === null) {
            return $result;
        }

        return (object) [
            'name' => 'divingOS',
            'slug' => 'divingos',
            'version' => $head['plugin_version'],
            'author' => 'divingOS',
            'homepage' => 'https://github.com/' . self::repo(),
            'requires' => '6.0',
            'requires_php' => '8.0',
            'last_updated' => $head['date'],
            'download_link' => $head['package'],
            'sections' => [
                'changelog' => '<h4>Recent changes on ' . esc_html(self::branch()) . '</h4><pre style="white-space:pre-wrap">' . esc_html($head['notes']) . '</pre>',
            ],
        ];
    }

    /**
     * Downloads the repository snapshot. GitHub answers the API URL with a
     * redirect to a short-lived signed link, which must be fetched WITHOUT
     * the token, so we resolve the redirect ourselves.
     *
     * @param mixed $reply
     * @return mixed
     */
    public static function download($reply, $package, $upgrader = null)
    {
        $prefix = 'https://api.github.com/repos/' . self::repo() . '/zipball/';
        if ($reply !== false || !is_string($package) || !str_starts_with($package, $prefix)) {
            return $reply;
        }

        $response = wp_remote_get($package, [
            'headers' => self::headers(),
            'redirection' => 0,
            'timeout' => 30,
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

    /**
     * The downloaded snapshot is the whole repository. Hand WordPress only the
     * plugin or theme folder from it, named "divingos" like the installed one.
     *
     * @param string|\WP_Error $source
     * @return string|\WP_Error
     */
    public static function selectSource($source, $remoteSource, $upgrader = null, $hookExtra = [])
    {
        if (is_wp_error($source) || !is_array($hookExtra)) {
            return $source;
        }

        if (($hookExtra['plugin'] ?? null) === self::pluginBasename()) {
            $subdir = self::PLUGIN_PATH;
        } elseif (($hookExtra['theme'] ?? null) === self::THEME_SLUG) {
            $subdir = self::THEME_PATH;
        } else {
            return $source;
        }

        $inner = trailingslashit($source) . $subdir;
        if (!is_dir($inner)) {
            return $source; // not a repository snapshot (e.g. a normal zip) — leave it alone
        }

        global $wp_filesystem;
        // WordPress installs the returned folder under its own name, so it must be "divingos".
        // $remoteSource is the private working folder the zip was unpacked into.
        $target = trailingslashit($remoteSource) . 'divingos';
        if ($wp_filesystem && $wp_filesystem->exists($target)) {
            $wp_filesystem->delete($target, true);
        }
        if (!$wp_filesystem || !$wp_filesystem->move($inner, $target)) {
            return new \WP_Error('divingos_source', 'Could not unpack the divingOS ' . ($subdir === self::PLUGIN_PATH ? 'plugin' : 'theme') . ' from the GitHub download.');
        }
        if ($subdir === self::PLUGIN_PATH && !is_file($target . '/vendor/autoload.php')) {
            return new \WP_Error('divingos_source', 'The plugin on GitHub is missing its vendor/ folder, so it was not installed. Commit WP/wp-content/plugins/divingos/vendor and try again.');
        }

        return trailingslashit($target);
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
