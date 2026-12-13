<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Session bootstrap and storage helpers.
 */
final class Session
{
    /** @var array<string, mixed> */
    private static array $config = [];

    /**
     * @param array<string, mixed> $config
     */
    public static function start(array $config): void
    {
        self::$config = $config;

        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $savePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Storage' . DIRECTORY_SEPARATOR . 'sessions';

        if (!is_dir($savePath)) {
            mkdir($savePath, 0775, true);
        }

        session_save_path($savePath);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        $name = (string) ($config['name'] ?? 'campus_event_session');
        session_name($name);

        session_set_cookie_params([
            'lifetime' => (int) ($config['lifetime'] ?? 0),
            'path' => (string) ($config['path'] ?? '/'),
            'domain' => (string) ($config['domain'] ?? ''),
            'secure' => (bool) ($config['secure'] ?? false),
            'httponly' => (bool) ($config['httponly'] ?? true),
            'samesite' => (string) ($config['samesite'] ?? 'Lax'),
        ]);

        session_start();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::ensureStarted();

        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::ensureStarted();
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        self::ensureStarted();
        unset($_SESSION[$key]);
    }

    public static function regenerate(): void
    {
        self::ensureStarted();

        if (!headers_sent()) {
            session_regenerate_id(true);
        }
    }

    /**
     * Removes all session data and replaces the session ID.
     */
    public static function clear(): void
    {
        self::ensureStarted();
        $_SESSION = [];

        if (!headers_sent()) {
            session_regenerate_id(true);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        return self::$config;
    }

    private static function ensureStarted(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Session belum dimulai.');
        }
    }
}
