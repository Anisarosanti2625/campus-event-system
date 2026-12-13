<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Database configuration.
 *
 * Credentials are read from environment variables so they are never stored in
 * versioned source files. The defaults below keep a standard XAMPP local
 * setup working out of the box; production deployments must set DB_* in the
 * environment (or a non-versioned .env file) and use a least-privilege user.
 */

return [
    'driver' => (string) Env::get('DB_CONNECTION', 'mysql'),
    'host' => (string) Env::get('DB_HOST', '127.0.0.1'),
    'port' => Env::int('DB_PORT', 3306),
    'database' => (string) Env::get('DB_DATABASE', 'campus_event_system'),
    'username' => (string) Env::get('DB_USERNAME', 'root'),
    'password' => (string) Env::get('DB_PASSWORD', ''),
    'charset' => (string) Env::get('DB_CHARSET', 'utf8mb4'),
    'collation' => (string) Env::get('DB_COLLATION', 'utf8mb4_unicode_ci'),
];
