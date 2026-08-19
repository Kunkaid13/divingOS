<?php

declare(strict_types=1);

use DivingOS\Core\Auth\AuthContext;
use DivingOS\Core\Http\CurrentRequest;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Http\Router;
use DivingOS\Core\Support\Config;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

Config::load(dirname(__DIR__) . '/config');
date_default_timezone_set((string) Config::get('app.timezone', 'UTC'));

session_name((string) Config::get('app.session_name'));
session_set_cookie_params([
    'lifetime' => (int) Config::get('app.session_lifetime_minutes') * 60,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => (($_SERVER['HTTPS'] ?? '') !== ''),
]);
session_start();

$logger = new Monolog\Logger('divingos');
$logger->pushHandler(new Monolog\Handler\StreamHandler(dirname(__DIR__) . '/storage/logs/app.log', Monolog\Logger::WARNING));

try {
    $basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $request = Request::capture($basePath === '/' ? '' : $basePath);
    AuthContext::resolve($request);
    CurrentRequest::set($request);

    $router = new Router();
    (require dirname(__DIR__) . '/routes/web.php')($router);
    (require dirname(__DIR__) . '/routes/api.php')($router);

    $response = $router->dispatch($request);
} catch (\Throwable $e) {
    $logger->error($e->getMessage(), ['exception' => $e]);

    $debug = (bool) Config::get('app.debug', false);
    $body = $debug
        ? '<h1>Server error</h1><pre>' . e($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>'
        : '<h1>Something went wrong</h1><p>Please try again shortly.</p>';
    $response = Response::html($body, 500);
}

$response->send();
