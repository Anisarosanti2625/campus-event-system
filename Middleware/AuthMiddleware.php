<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/**
 * Rejects requests without an authenticated session.
 */
final class AuthMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $user = Auth::user();

        if ($user === null) {
            return Response::error('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $request->setAttribute('user', $user);

        return $next($request);
    }
}
