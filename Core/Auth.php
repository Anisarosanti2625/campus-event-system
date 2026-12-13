<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\User;

/**
 * Session-backed authentication.
 *
 * Only the user ID is stored in the session. The user record (including role)
 * is reloaded from the database on each request so role changes are respected.
 */
final class Auth
{
    private const USER_ID_KEY = 'auth_user_id';
    private const LOGIN_AT_KEY = 'auth_login_at';

    /**
     * @param array<string, mixed> $user
     */
    public static function login(array $user): void
    {
        Session::regenerate();
        Session::set(self::USER_ID_KEY, (int) $user['id']);
        Session::set(self::LOGIN_AT_KEY, time());
        Csrf::rotate();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        $id = Session::get(self::USER_ID_KEY);

        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return null;
        }

        /** @var array<string, mixed>|null $user */
        $user = (new User())->findById((int) $id);

        if ($user === null) {
            self::logout();
            return null;
        }

        return User::publicData($user);
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function logout(): void
    {
        Session::clear();
        Csrf::rotate();
    }
}
