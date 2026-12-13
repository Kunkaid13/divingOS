<?php

declare(strict_types=1);

namespace DivingOS\Core\Http;

use DivingOS\Core\Http\Middleware\Middleware;
use FastRoute\Dispatcher;
use FastRoute\RouteCollector;

use function FastRoute\simpleDispatcher;

/**
 * Wraps nikic/fast-route with a small middleware pipeline. routes/web.php
 * and routes/api.php each get a Router instance and call get()/post()/etc.
 * Middleware entries are either a class-string implementing Middleware, or
 * [ClassName::class, ...constructorArgs] for parameterised middleware
 * (e.g. RequireCapability).
 */
final class Router
{
    /** @var array<int, array{method: string, path: string, handler: mixed, middleware: array}> */
    private array $routes = [];

    public function get(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    public function put(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('PUT', $path, $handler, $middleware);
    }

    public function delete(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('DELETE', $path, $handler, $middleware);
    }

    private function add(string $method, string $path, mixed $handler, array $middleware): void
    {
        $this->routes[] = [
            'method' => $method,
            'path' => $path,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $routes = $this->routes;

        $dispatcher = simpleDispatcher(function (RouteCollector $r) use ($routes): void {
            foreach ($routes as $index => $route) {
                $r->addRoute($route['method'], $route['path'], $index);
            }
        });

        $routeInfo = $dispatcher->dispatch($request->method, $request->path);

        switch ($routeInfo[0]) {
            case Dispatcher::NOT_FOUND:
                return $request->isApi()
                    ? Response::json(['error' => 'Not found'], 404)
                    : Response::view('errors/404', [], 'layouts/app', 404);

            case Dispatcher::METHOD_NOT_ALLOWED:
                return $request->isApi()
                    ? Response::json(['error' => 'Method not allowed'], 405)
                    : Response::html('Method not allowed', 405);

            case Dispatcher::FOUND:
                $route = $this->routes[$routeInfo[1]];
                $request->params = $routeInfo[2];

                foreach ($route['middleware'] as $middleware) {
                    $instance = $this->resolveMiddleware($middleware);
                    $result = $instance->handle($request);
                    if ($result !== null) {
                        return $result;
                    }
                }

                return $this->callHandler($route['handler'], $request);

            default:
                return Response::html('Server error', 500);
        }
    }

    private function resolveMiddleware(mixed $middleware): Middleware
    {
        if (is_array($middleware)) {
            $class = array_shift($middleware);
            return new $class(...$middleware);
        }

        return new $middleware();
    }

    private function callHandler(mixed $handler, Request $request): Response
    {
        if (is_array($handler)) {
            [$class, $method] = $handler;
            $controller = new $class();
            return $controller->$method($request);
        }

        return $handler($request);
    }
}
