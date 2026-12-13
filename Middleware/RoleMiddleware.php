<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/**
 * Rejects authenticated users whose role is not allowed.
 */
final class RoleMiddleware implements Middleware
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
            return Response::error('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $role = strtolower((string) ($user['role'] ?? ''));

        if (!in_array($role, $this->roles, true)) {
            return Response::error('Anda tidak memiliki hak akses untuk fitur ini.', 403, [], 'FORBIDDEN');
        }

        $request->setAttribute('user', $user);

        return $next($request);
    }
}
