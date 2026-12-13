<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Application bootstrap: configuration, database, session, routes, dispatch.
 */
final class App
{
    private Router $router;

    /**
     * @param array<string, mixed> $appConfig
     * @param array<string, mixed> $databaseConfig
     * @param array<string, mixed> $authConfig
     */
    public function __construct(
        private array $appConfig,
        array $databaseConfig,
        array $authConfig
    ) {
        date_default_timezone_set((string) ($appConfig['timezone'] ?? 'UTC'));

        Database::configure($databaseConfig);

        /** @var array<string, mixed> $sessionConfig */
        $sessionConfig = $authConfig['session'] ?? [];
        Session::start($sessionConfig);

        $this->router = new Router();
        $this->loadRoutes();
    }

    public function run(): void
    {
        try {
            $request = Request::fromGlobals();
            $response = $this->router->dispatch($request);
        } catch (Throwable $exception) {
            ErrorHandler::render($exception);
            return;
        }

        $response->header('X-Content-Type-Options', 'nosniff');
        $response->header('X-Frame-Options', 'DENY');
        $response->header('Referrer-Policy', 'no-referrer');
        $response->header('Cache-Control', 'no-store');

        $hsts = $this->hstsHeaderValue();

        if ($hsts !== null && $request->isSecure()) {
            $response->header('Strict-Transport-Security', $hsts);
        }

        header_remove('X-Powered-By');

        $response->send();
    }

    private function hstsHeaderValue(): ?string
    {
        /** @var array<string, mixed> $hsts */
        $hsts = is_array($this->appConfig['hsts'] ?? null) ? $this->appConfig['hsts'] : [];

        if (($hsts['enabled'] ?? false) !== true) {
            return null;
        }

        $maxAge = max(0, (int) ($hsts['max_age'] ?? 31536000));
        $value = 'max-age=' . $maxAge;

        if (($hsts['include_subdomains'] ?? false) === true) {
            $value .= '; includeSubDomains';
        }

        return $value;
    }

    private function loadRoutes(): void
    {
        $basePath = dirname(__DIR__);

        foreach (['Routes/api.php', 'Routes/web.php'] as $file) {
            $path = $basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file);

            if (!is_file($path)) {
                continue;
            }

            $routes = require $path;

            if (!is_array($routes)) {
                continue;
            }

            foreach ($routes as $route) {
                if (!is_array($route) || count($route) < 3) {
                    continue;
                }

                [$method, $uri, $action] = $route;
                $middleware = $route[3] ?? [];

                $this->router->add(
                    (string) $method,
                    (string) $uri,
                    $action,
                    is_array($middleware) ? $middleware : []
                );
            }
        }
    }
}
