<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;

/**
 * Requires a valid CSRF token for state-changing HTTP methods.
 */
final class CsrfMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        if ($request->isSafeMethod()) {
            return $next($request);
        }

        $token = $request->header(Csrf::HEADER_NAME);
        $field = $request->input(Csrf::FIELD_NAME);

        if (($token === null || $token === '') && is_string($field)) {
            $token = $field;
        }

        if (!Csrf::validate($token)) {
            return Response::error(
                'CSRF token tidak valid atau kedaluwarsa.',
                403,
                [],
                'CSRF_TOKEN_INVALID'
            );
        }

        return $next($request);
    }
}
