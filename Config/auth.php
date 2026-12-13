<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Authentication, session, and validation configuration.
 *
 * Session cookie is scoped to the project folder so it is not shared with
 * other local XAMPP projects. `SESSION_SECURE` must be enabled on HTTPS
 * deployments; it stays disabled by default so localhost HTTP keeps working.
 */

return [
    'session' => [
        'name' => 'campus_event_session',
        'lifetime' => 0,
        'path' => (string) Env::get('SESSION_PATH', '/campus-event-system/'),
        'domain' => '',
        'secure' => Env::bool('SESSION_SECURE', false),
        'httponly' => true,
        'samesite' => 'Lax',
    ],

    'password' => [
        'min_length' => 8,
        'max_length' => 72,
    ],

    'csrf' => [
        'header' => 'X-CSRF-Token',
        'field' => '_csrf_token',
        'token_bytes' => 32,
    ],

    /*
     * Login brute-force protection.
     *
     * The identifier window is per IP + NIM/email; the IP window is a wider
     * safety net for credential stuffing across many accounts. Both are
     * fixed windows handled by Core\RateLimiter.
     */
    'login' => [
        'rate_limit' => [
            'identifier' => [
                'max_attempts' => Env::int('LOGIN_MAX_ATTEMPTS', 5),
                'window_seconds' => Env::int('LOGIN_WINDOW_SECONDS', 300),
            ],
            'ip' => [
                'max_attempts' => Env::int('LOGIN_IP_MAX_ATTEMPTS', 20),
                'window_seconds' => Env::int('LOGIN_IP_WINDOW_SECONDS', 300),
            ],
        ],
    ],

    /*
     * Legacy activation-code registration (/api/auth/activation and
     * /api/auth/register). Disabled by default because the supported flow is
     * NIM + email OTP. The old tables/data are intentionally kept.
     */
    'legacy_registration_enabled' => Env::bool('LEGACY_REGISTRATION_ENABLED', false),

    /*
     * Registration OTP policy.
     *
     * The verify token lives only in the requester's session; its hash is
     * stored in registration_otps. Timestamps are handled as UTC by the
     * registration models.
     */
    'registration' => [
        'otp' => [
            'length' => 6,
            'ttl_seconds' => 600,
            'max_attempts' => 5,
            'resend_cooldown_seconds' => 60,
            'max_sends_per_hour' => 5,
            'send_window_seconds' => 3600,
        ],

        'rate_limit' => [
            'lookup' => ['max_attempts' => 20, 'window_seconds' => 300],
            'request_otp' => ['max_attempts' => 5, 'window_seconds' => 3600],
            'resend_otp' => ['max_attempts' => 5, 'window_seconds' => 3600],
            'verify' => ['max_attempts' => 15, 'window_seconds' => 900],
        ],

        'session_verify_key' => 'registration_verify_tokens',
    ],
];
