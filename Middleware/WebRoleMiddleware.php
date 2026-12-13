<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/**
 * Protects browser pages based on the authenticated user's role.
 *
 * Anonymous visitors are redirected to login. Authenticated users with the
 * wrong role are redirected to the dashboard that belongs to their role.
 */
final class WebRoleMiddleware implements Middleware
{
    /** @var array<int, string> */
    private array $roles;

    public function __construct(string ...$roles)
    {
        $this->roles = array_values(array_map(
            static fn (string $role): string => strtolower($role),
            $roles
        ));
    }

    public function handle(Request $request, callable $next): Response
    {
        /** @var array<string, mixed>|null $user */
        $user = $request->attribute('user');

        if (!is_array($user)) {
            $user = Auth::user();
        }

        if ($user === null) {
            return Response::redirect(WebAuthMiddleware::baseUrl() . '/login');
        }

        $role = strtolower((string) ($user['role'] ?? ''));

        if (!in_array($role, $this->roles, true)) {
            $dashboard = $role === 'panitia' ? '/panitia/dashboard' : '/mahasiswa/dashboard';

            return Response::redirect(WebAuthMiddleware::baseUrl() . $dashboard);
        }

        $request->setAttribute('user', $user);

        return $next($request);
    }
}
