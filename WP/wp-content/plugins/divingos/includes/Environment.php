<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

use DivingOS\Core\Auth\AuthContext;
use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Mail\Mailer;
use DivingOS\Core\Support\Config;

/**
 * Points the divingOS app at WordPress instead of a .env file: URLs under
 * home_url('/app'), WP's database (or DIVINGOS_DB_* constants), storage in
 * wp-content/uploads/divingos, WP nonces for CSRF, the WP user as identity
 * and wp_mail() for email. Idempotent — safe to call from any hook.
 */
final class Environment
{
    public const NONCE_ACTION = 'divingos_csrf';

    private static bool $configured = false;

    public static function configure(): void
    {
        if (self::$configured) {
            return;
        }
        self::$configured = true;

        Config::load(DIVINGOS_PLUGIN_DIR . '/config');

        Config::set('app.url', untrailingslashit(home_url('/' . Plugin::base())));
        Config::set('app.asset_url', plugins_url('assets', DIVINGOS_PLUGIN_FILE));
        Config::set('app.asset_path', DIVINGOS_PLUGIN_DIR . '/assets');
        Config::set('app.storage_path', self::storagePath());
        Config::set('app.debug', defined('WP_DEBUG') && WP_DEBUG);
        Config::set('app.env', defined('WP_DEBUG') && WP_DEBUG ? 'local' : 'production');
        // Stable per-site secret derived from wp-config salts — no extra setup.
        Config::set('app.jwt_secret', hash_hmac('sha256', 'divingos-jwt', wp_salt('auth')));
        Config::set('app.key', hash_hmac('sha256', 'divingos-app', wp_salt('secure_auth')));

        foreach (self::database() as $key => $value) {
            Config::set('database.' . $key, $value);
        }

        Config::set('services.mail.from_name', get_bloginfo('name') ?: 'divingOS');

        Csrf::useHandlers(
            static fn (): string => wp_create_nonce(self::NONCE_ACTION),
            static fn (string $token): bool => wp_verify_nonce($token, self::NONCE_ACTION) !== false,
        );
        AuthContext::setUserResolver([UserBridge::class, 'current']);
        Mailer::swap(new WpMailer());
    }

    /**
     * divingOS tables live in WordPress's own database by default. Point
     * them elsewhere (e.g. an existing standalone `divingos` database) with
     * DIVINGOS_DB_HOST / DIVINGOS_DB_NAME / DIVINGOS_DB_USER /
     * DIVINGOS_DB_PASSWORD in wp-config.php.
     *
     * @return array{host: string, port: int, database: string, username: string, password: string}
     */
    public static function database(): array
    {
        $rawHost = defined('DIVINGOS_DB_HOST') ? DIVINGOS_DB_HOST : DB_HOST;
        $host = $rawHost;
        $port = 3306;
        // WP allows "host:port" (and "host:/socket", which PDO-by-host can't use).
        if (preg_match('/^(.+):(\d+)$/', $rawHost, $m)) {
            $host = $m[1];
            $port = (int) $m[2];
        }
        if ($host === 'localhost') {
            $host = '127.0.0.1';
        }

        return [
            'host' => $host,
            'port' => $port,
            'database' => defined('DIVINGOS_DB_NAME') ? DIVINGOS_DB_NAME : DB_NAME,
            'username' => defined('DIVINGOS_DB_USER') ? DIVINGOS_DB_USER : DB_USER,
            'password' => defined('DIVINGOS_DB_PASSWORD') ? DIVINGOS_DB_PASSWORD : DB_PASSWORD,
        ];
    }

    /** Writable, web-inaccessible storage root (media is streamed via the app, never served directly). */
    public static function storagePath(): string
    {
        $uploads = wp_upload_dir(null, false);

        return wp_normalize_path($uploads['basedir'] . '/divingos');
    }

    public static function ensureStorage(): void
    {
        $base = self::storagePath();
        foreach (['', '/media', '/logs', '/imports'] as $dir) {
            wp_mkdir_p($base . $dir);
        }
        if (!is_file($base . '/.htaccess')) {
            file_put_contents(
                $base . '/.htaccess',
                "# divingOS private storage — files are streamed through the app with access checks.\n"
                . "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n"
            );
        }
        if (!is_file($base . '/index.php')) {
            file_put_contents($base . '/index.php', "<?php\n// Silence is golden.\n");
        }
    }
}
