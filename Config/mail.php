<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Email / SMTP configuration.
 *
 * Values are read from environment variables so real credentials are never
 * stored in source code. Defaults point to Mailpit, a local mail catcher that
 * listens on 127.0.0.1:1025, so development works without a real SMTP server.
 *
 * Copy .env.example to .env and fill in credentials for a real SMTP provider.
 * The .env file is ignored by Git.
 */

return [
    'transport' => (string) Env::get('MAIL_TRANSPORT', 'smtp'),

    'from' => [
        'address' => (string) Env::get('MAIL_FROM_ADDRESS', 'no-reply@campus.test'),
        'name' => (string) Env::get('MAIL_FROM_NAME', 'Campus Event System'),
    ],

    'smtp' => [
        'host' => (string) Env::get('MAIL_HOST', '127.0.0.1'),
        'port' => Env::int('MAIL_PORT', 1025),
        'username' => (string) Env::get('MAIL_USERNAME', ''),
        'password' => (string) Env::get('MAIL_PASSWORD', ''),
        // '', 'tls' (STARTTLS, usually port 587), or 'ssl' (SMTPS, usually port 465).
        'encryption' => strtolower((string) Env::get('MAIL_ENCRYPTION', '')),
        'timeout' => Env::int('MAIL_TIMEOUT', 10),
        'debug' => Env::int('MAIL_DEBUG', 0),
    ],

    'test' => [
        'to' => (string) Env::get('MAIL_TEST_TO', ''),
    ],
];
