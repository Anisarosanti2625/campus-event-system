<?php

declare(strict_types=1);

/**
 * Minimal PSR-4 style autoloader for the App namespace.
 *
 * Example mapping:
 *   App\Core\Router          -> Core/Router.php
 *   App\Controllers\Api\Auth -> Controllers/Api/Auth.php
 *   App\Models\User          -> Models/User.php
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = dirname(__DIR__) . DIRECTORY_SEPARATOR
        . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});
