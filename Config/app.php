<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Application configuration.
 *
 * Values that differ per environment are read from environment variables
 * (see .env.example). Debug output is disabled by default and must be
 * explicitly enabled for local development. HSTS is only sent when it is
 * enabled here *and* the current request arrived over HTTPS.
 */

return [
    'name' => 'Campus Event System',
    'env' => (string) Env::get('APP_ENV', 'local'),
    'debug' => Env::bool('APP_DEBUG', false),
    'base_url' => (string) Env::get('APP_URL', 'http://localhost:8080/campus-event-system/Public'),
    'timezone' => (string) Env::get('APP_TIMEZONE', 'Asia/Jakarta'),

    'hsts' => [
        'enabled' => Env::bool('APP_HSTS', false),
        'max_age' => Env::int('APP_HSTS_MAX_AGE', 31536000),
        'include_subdomains' => Env::bool('APP_HSTS_SUBDOMAINS', false),
    ],
];
