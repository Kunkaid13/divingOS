<?php

declare(strict_types=1);

use DivingOS\Core\Auth\AuthContext;
use DivingOS\Core\Http\CurrentRequest;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Router;
use DivingOS\Core\Support\Config;

$appDir = dirname(__DIR__);

// Fail loudly and specifically instead of a blank page if the app root
// isn't where this file expects it. Zero dependencies of its own, so it
// always works even if nothing else does yet.
if (!is_file($appDir . '/vendor/autoload.php')) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<h1>divingOS setup incomplete</h1>'
        . '<p>Could not find <code>' . htmlspecialchars($appDir . '/vendor/autoload.php', ENT_QUOTES) . '</code>. '
        . 'Run <code>composer install</code> in the project root.</p>';
    exit;
}

// Everything from here on (missing PHP extension, a bad .env value, etc.)
// is caught below and logged + shown as a clean message instead of a blank
// white page. The catch block deliberately avoids calling into the app's
// own classes (Response, e(), etc.) in case autoload itself is what failed.
try {
    require $appDir . '/vendor/autoload.php';

    $dotenv = Dotenv\Dotenv::createImmutable($appDir);
    $dotenv->safeLoad();

    Config::load($appDir . '/config');
    date_default_timezone_set((string) Config::get('app.timezone', 'UTC'));

    // Many shared hosts (cPanel included) run PHP with an open_basedir that
    // excludes the system's default session.save_path, so session_start()
    // silently fails to persist anything — every login then fails identically,
    // since Csrf::verify() is entirely $_SESSION-backed. Pointing it at a
    // folder inside the app itself sidesteps that; storage/sessions/ needs
    // the same writable permissions as storage/media|logs|imports.
    $sessionPath = $appDir . '/storage/sessions';
    if (is_dir($sessionPath) && is_writable($sessionPath)) {
        session_save_path($sessionPath);
    }

    // Detect HTTPS through a reverse proxy/load balancer too (common on
    // shared hosting where PHP itself sees a plain HTTP connection even
    // though the visitor is on HTTPS) — getting this wrong the "secure=true
    // when actually HTTP" way makes the browser refuse to store the session
    // cookie at all, which also breaks login silently.
    $isHttps = (($_SERVER['HTTPS'] ?? '') !== '')
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_name((string) Config::get('app.session_name'));
    session_set_cookie_params([
        'lifetime' => (int) Config::get('app.session_lifetime_minutes') * 60,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();

    $logger = new Monolog\Logger('divingos');
    $logger->pushHandler(new Monolog\Handler\StreamHandler($appDir . '/storage/logs/app.log', Monolog\Logger::WARNING));

    $basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $request = Request::capture($basePath === '/' ? '' : $basePath);
    AuthContext::resolve($request);
    CurrentRequest::set($request);

    $router = new Router();
    (require $appDir . '/routes/web.php')($router);
    (require $appDir . '/routes/api.php')($router);

    $response = $router->dispatch($request);
    $response->send();
} catch (\Throwable $e) {
    // The logger above might not exist yet if the failure happened before
    // it was constructed (e.g. a bad .env value, missing extension) — fall
    // back to PHP's own error_log() plus a direct file write so nothing is
    // silently swallowed either way.
    if (isset($logger)) {
        $logger->error($e->getMessage(), ['exception' => $e]);
    } else {
        @error_log('[divingos bootstrap] ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        if (is_dir($appDir . '/storage/logs') && is_writable($appDir . '/storage/logs')) {
            @file_put_contents(
                $appDir . '/storage/logs/app.log',
                '[' . date('c') . '] divingos.ERROR: ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n",
                FILE_APPEND
            );
        }
    }

    $debug = class_exists(Config::class) && (bool) Config::get('app.debug', false);

    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    if ($debug) {
        echo '<h1>Server error</h1><pre>' . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString(), ENT_QUOTES) . '</pre>';
    } else {
        echo '<h1>Something went wrong</h1><p>Please try again shortly. Check storage/logs/app.log for details.</p>';
    }
}
