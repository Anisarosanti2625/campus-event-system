<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/**
 * Protects browser pages that require an authenticated session.
 *
 * Unlike AuthMiddleware (used by the REST API, which returns 401 JSON),
 * this middleware redirects anonymous visitors to the login page.
 */
final class WebAuthMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $user = Auth::user();

        if ($user === null) {
            return Response::redirect(self::baseUrl() . '/login');
        }

        $request->setAttribute('user', $user);

        return $next($request);
    }

    public static function baseUrl(): string
    {
        $config = require dirname(__DIR__) . '/Config/app.php';

        return rtrim((string) ($config['base_url'] ?? ''), '/');
    }
}
