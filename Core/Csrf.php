<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CSRF token lifecycle backed by the PHP session.
 */
final class Csrf
{
    public const SESSION_KEY = '_csrf_token';
    public const HEADER_NAME = 'X-CSRF-Token';
    public const FIELD_NAME = '_csrf_token';

    public static function token(): string
    {
        $token = Session::get(self::SESSION_KEY);

        if (!is_string($token) || $token === '') {
            return self::rotate();
        }

        return $token;
    }

    public static function rotate(): string
    {
        $token = bin2hex(random_bytes(32));
        Session::set(self::SESSION_KEY, $token);

        return $token;
    }

    public static function validate(?string $token): bool
    {
        $expected = Session::get(self::SESSION_KEY);

        if (!is_string($expected) || $expected === '' || $token === null || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }
}
