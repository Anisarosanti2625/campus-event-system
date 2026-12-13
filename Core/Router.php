<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\Middleware;
use RuntimeException;
use Throwable;

/**
 * REST API router with per-route middleware support.
 *
 * Route definition format:
 *   [METHOD, PATH, ACTION, MIDDLEWARE[]]
 */
final class Router
{
    /** @var array<int, array<string, mixed>> */
    private array $routes = [];

    /**
     * @param callable|array{0: class-string, 1: string} $action
     * @param array<int, mixed> $middleware
     */
    public function add(string $method, string $path, callable|array $action, array $middleware = []): void
    {
        $path = self::normalizePath($path);

        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $path,
            'pattern' => self::compilePattern($path),
            'action' => $action,
            'middleware' => $middleware,
        ];
    }

    /**
     * @param callable|array{0: class-string, 1: string} $action
     * @param array<int, mixed> $middleware
     */
    public function get(string $path, callable|array $action, array $middleware = []): void
    {
        $this->add('GET', $path, $action, $middleware);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $action
     * @param array<int, mixed> $middleware
     */
    public function post(string $path, callable|array $action, array $middleware = []): void
    {
        $this->add('POST', $path, $action, $middleware);
    }

    public function dispatch(Request $request): Response
    {
        $allowed = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['pattern'], $request->path(), $matches)) {
                continue;
            }

            if ($route['method'] !== $request->method()) {
                $allowed[$route['method']] = true;
                continue;
            }

            $params = [];

            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            $request->setAttribute('route_params', $params);

            return $this->runMiddleware(
                $route['middleware'],
                $request,
                fn (Request $req): Response => $this->invokeAction($route['action'], $req)
            );
        }

        if ($allowed !== []) {
            $allow = implode(', ', array_keys($allowed));

            return Response::error('Metode HTTP tidak diizinkan.', 405, [], 'METHOD_NOT_ALLOWED')
                ->header('Allow', $allow);
        }

        return Response::error('Endpoint tidak ditemukan.', 404, [], 'NOT_FOUND');
    }

    /**
     * @param array<int, mixed> $middleware
     */
    private function runMiddleware(array $middleware, Request $request, callable $final): Response
    {
        $next = $final;

        foreach (array_reverse($middleware) as $entry) {
            $next = function (Request $req) use ($entry, $next): Response {
                $instance = $this->resolveMiddleware($entry);

                return $instance->handle($req, $next);
            };
        }

        return $next($request);
    }

    private function resolveMiddleware(mixed $entry): Middleware
    {
        if ($entry instanceof Middleware) {
            return $entry;
        }

        if (is_string($entry) && class_exists($entry)) {
            $instance = new $entry();

            if ($instance instanceof Middleware) {
                return $instance;
            }
        }

        if (is_array($entry) && isset($entry[0]) && is_string($entry[0]) && class_exists($entry[0])) {
            $arguments = isset($entry[1]) && is_array($entry[1]) ? array_values($entry[1]) : [];
            $instance = new $entry[0](...$arguments);

            if ($instance instanceof Middleware) {
                return $instance;
            }
        }

        throw new RuntimeException('Middleware tidak valid.');
    }

    /**
     * @param callable|array{0: class-string, 1: string} $action
     */
    private function invokeAction(callable|array $action, Request $request): Response
    {
        if (
            is_array($action)
            && isset($action[0], $action[1])
            && is_string($action[0])
            && is_string($action[1])
            && class_exists($action[0])
        ) {
            $controller = new $action[0]();
            $result = $controller->{$action[1]}($request);

            if (!$result instanceof Response) {
                throw new RuntimeException('Controller tidak mengembalikan Response.');
            }

            return $result;
        }

        if (is_callable($action)) {
            $result = $action($request);

            if (!$result instanceof Response) {
                throw new RuntimeException('Route action tidak mengembalikan Response.');
            }

            return $result;
        }

        throw new RuntimeException('Route action tidak valid.');
    }

    private static function compilePattern(string $path): string
    {
        $pattern = preg_replace_callback(
            '/\{([A-Za-z_][A-Za-z0-9_]*)\}/',
            static fn (array $matches): string => '(?P<' . $matches[1] . '>[^/]+)',
            $path
        );

        return '#^' . $pattern . '$#';
    }

    private static function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
