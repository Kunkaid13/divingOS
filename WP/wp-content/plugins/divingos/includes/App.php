<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

use DivingOS\Core\Auth\AuthContext;
use DivingOS\Core\Auth\AuthService;
use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\CurrentRequest;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Http\Router;
use DivingOS\Core\Http\View;
use DivingOS\Core\Support\Config;

/**
 * Serves /{base}/* through the divingOS router (same routes/web.php and
 * routes/api.php as the standalone app). Pages are wrapped in the active
 * theme's header/footer when the theme declares
 * add_theme_support('divingos'); otherwise the app's own standalone layout
 * is used.
 */
final class App
{
    private static bool $handling = false;
    private static ?string $pageTitle = null;

    public static function isAppRequest(): bool
    {
        return self::$handling;
    }

    public static function setPageTitle(?string $title): void
    {
        self::$pageTitle = $title;
    }

    public static function maybeHandle(): void
    {
        if (!get_query_var(Plugin::QUERY_VAR)) {
            return;
        }
        self::$handling = true;
        Environment::configure();

        global $wp_query;
        $wp_query->is_404 = false;
        $wp_query->is_home = false;

        // WordPress adds magic quotes to the superglobals; the app expects raw values.
        $_GET = wp_unslash($_GET);
        $_POST = wp_unslash($_POST);
        $_COOKIE = wp_unslash($_COOKIE);
        $_SERVER = wp_unslash($_SERVER);

        add_filter('pre_get_document_title', static function (string $title): string {
            return self::$pageTitle !== null ? self::$pageTitle . ' — ' . get_bloginfo('name') : $title;
        });
        add_filter('body_class', static function (array $classes): array {
            $classes[] = 'divingos-app';

            return $classes;
        });
        add_action('wp_enqueue_scripts', [self::class, 'enqueueAssets'], 20);

        if (apply_filters('divingos_use_theme_layout', current_theme_supports('divingos'))) {
            View::override('layouts/app', DIVINGOS_PLUGIN_DIR . '/templates/layout-theme.php');
        }

        $request = null;
        try {
            $basePath = rtrim((string) parse_url(home_url('/' . Plugin::base()), PHP_URL_PATH), '/');
            $request = Request::capture($basePath);
            // Route patterns have no trailing slash; WP links often do.
            $request->path = '/' . trim($request->path, '/');

            AuthContext::resolve($request);
            CurrentRequest::set($request);

            $response = self::intercept($request) ?? self::dispatch($request);
        } catch (\Throwable $e) {
            $response = self::errorResponse($e, $request);
        }

        nocache_headers();
        $response->send();
        exit;
    }

    public static function enqueueAssets(): void
    {
        wp_enqueue_style('divingos-base');
        wp_enqueue_script('divingos-app');
    }

    private static function dispatch(Request $request): Response
    {
        $router = new Router();
        (require DIVINGOS_PLUGIN_DIR . '/routes/web.php')($router);
        (require DIVINGOS_PLUGIN_DIR . '/routes/api.php')($router);

        return $router->dispatch($request);
    }

    /**
     * Requests WordPress owns rather than the app: account screens map to
     * wp-login.php, logout ends the WP session, and API token login checks
     * WP credentials.
     */
    private static function intercept(Request $request): ?Response
    {
        $path = $request->path;

        if ($request->isApi() && $request->method !== 'GET' && $request->bearerToken() === null
            && is_user_logged_in() && !self::isSameOrigin($request)) {
            // Cookie-authenticated API writes must come from this site's own pages
            // (bearer-token clients can't be driven cross-site, so they're exempt).
            return Response::json(['error' => 'Cross-origin request rejected'], 403);
        }

        switch ($path) {
            case '/login':
                return Response::redirect($request->isAuthenticated()
                    ? self::redirectTarget($request)
                    : wp_login_url(self::redirectTarget($request)));

            case '/register':
                if ($request->isAuthenticated()) {
                    return Response::redirect(app_url('dashboard'));
                }

                return Response::redirect(get_option('users_can_register')
                    ? wp_registration_url()
                    : wp_login_url(app_url('dashboard')));

            case '/forgot-password':
                return Response::redirect(wp_lostpassword_url(app_url('dashboard')));

            case '/reset-password':
            case '/verify-email':
            case '/resend-verification':
                return Response::redirect(wp_login_url(app_url('dashboard')));

            case '/logout':
                if ($request->method === 'POST' && Csrf::verify($request->input('_csrf'))) {
                    wp_logout();

                    return Response::redirect(app_url());
                }

                return Response::redirect(app_url($request->isAuthenticated() ? 'dashboard' : ''));

            case '/api/v1/auth/login':
                return $request->method === 'POST' ? self::apiLogin($request) : null;
        }

        return null;
    }

    private static function apiLogin(Request $request): Response
    {
        $wpUser = wp_authenticate((string) $request->input('email', ''), (string) $request->input('password', ''));
        if (is_wp_error($wpUser)) {
            return Response::json(['error' => 'Incorrect email or password.'], 422);
        }

        $user = UserBridge::ensureFor($wpUser);
        if ($user === null) {
            return Response::json(['error' => 'This account is not active.'], 422);
        }

        return Response::json(['user' => $user, 'token' => AuthService::issueJwt((int) $user['id'])]);
    }

    /** ?redirect=/dives (set by RequireAuth) back to an app URL — app-relative paths only. */
    private static function redirectTarget(Request $request): string
    {
        $target = (string) $request->query('redirect', '');
        if ($target === '' || !str_starts_with($target, '/') || str_starts_with($target, '//')) {
            return app_url('dashboard');
        }

        return app_url(ltrim($target, '/'));
    }

    private static function isSameOrigin(Request $request): bool
    {
        $source = $request->header('origin') ?? $request->header('referer');
        if ($source === null) {
            return false;
        }

        $home = wp_parse_url(home_url());
        $from = wp_parse_url($source);

        return isset($from['host'], $home['host'])
            && strtolower($from['host']) === strtolower($home['host'])
            && ($from['port'] ?? null) === ($home['port'] ?? null);
    }

    private static function errorResponse(\Throwable $e, ?Request $request): Response
    {
        $logFile = storage_path('logs/app.log');
        if (is_dir(dirname($logFile)) && is_writable(dirname($logFile))) {
            @file_put_contents(
                $logFile,
                '[' . gmdate('c') . '] divingos.ERROR: ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n",
                FILE_APPEND | LOCK_EX
            );
        }
        error_log('[divingos] ' . $e->getMessage());

        $debug = (bool) Config::get('app.debug', false);
        $isApi = $request?->isApi() ?? str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/');

        if ($isApi) {
            return Response::json(['error' => $debug ? $e->getMessage() : 'Server error'], 500);
        }

        $message = $e instanceof AccountConflictException
            ? $e->getMessage()
            : 'Something went wrong. Please try again shortly.';
        if (!($e instanceof AccountConflictException) && current_user_can('manage_options') && !Migrator::isUpToDate()) {
            $message = 'divingOS has database updates that haven\'t run yet. Go to Settings → divingOS and click Run migrations, then try again.';
        }
        $body = '<h1>divingOS error</h1><p>' . esc_html($message) . '</p>';
        if ($debug) {
            $body .= '<pre style="white-space:pre-wrap">' . esc_html($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>';
        }
        $body .= '<p><a href="' . esc_url(home_url('/')) . '">Back to the site</a></p>';

        return Response::html('<!doctype html><meta charset="utf-8"><title>divingOS error</title><body style="font-family:system-ui;max-width:720px;margin:40px auto;padding:0 16px">' . $body, 500);
    }
}
