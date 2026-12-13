<?php

declare(strict_types=1);

use App\Controllers\Api\AuthController;
use App\Controllers\Api\MahasiswaController;
use App\Controllers\Api\PanitiaController;
use App\Controllers\Api\RegistrationController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;

/**
 * REST API routes.
 *
 * Format: [METHOD, PATH, ACTION, MIDDLEWARE[]]
 */
return [
    ['GET', '/api/auth/csrf', [AuthController::class, 'csrf'], []],

    ['POST', '/api/auth/activation', [AuthController::class, 'validateActivation'], [
        CsrfMiddleware::class,
    ]],

    ['POST', '/api/auth/register', [AuthController::class, 'register'], [
        CsrfMiddleware::class,
    ]],

    ['POST', '/api/auth/login', [AuthController::class, 'login'], [
        CsrfMiddleware::class,
    ]],

    ['POST', '/api/auth/logout', [AuthController::class, 'logout'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
    ]],

    ['GET', '/api/auth/me', [AuthController::class, 'me'], [
        AuthMiddleware::class,
    ]],

    // NIM-based registration with email OTP (public, CSRF-protected).
    ['POST', '/api/auth/registration/lookup', [RegistrationController::class, 'lookup'], [
        CsrfMiddleware::class,
    ]],

    ['POST', '/api/auth/registration/request-otp', [RegistrationController::class, 'requestOtp'], [
        CsrfMiddleware::class,
    ]],

    ['POST', '/api/auth/registration/resend-otp', [RegistrationController::class, 'resendOtp'], [
        CsrfMiddleware::class,
    ]],

    ['POST', '/api/auth/registration/verify', [RegistrationController::class, 'verify'], [
        CsrfMiddleware::class,
    ]],

    // Mahasiswa REST API (authenticated and role-restricted).
    ['GET', '/api/mahasiswa/dashboard', [MahasiswaController::class, 'dashboard'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['mahasiswa']],
    ]],

    ['GET', '/api/mahasiswa/events', [MahasiswaController::class, 'events'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['mahasiswa']],
    ]],

    ['GET', '/api/mahasiswa/events/{id}', [MahasiswaController::class, 'eventDetail'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['mahasiswa']],
    ]],

    ['POST', '/api/mahasiswa/tickets/claim', [MahasiswaController::class, 'claimTicket'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['mahasiswa']],
        CsrfMiddleware::class,
    ]],

    ['GET', '/api/mahasiswa/tickets', [MahasiswaController::class, 'tickets'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['mahasiswa']],
    ]],

    // Panitia REST API (authenticated and role-restricted).
    ['GET', '/api/panitia/dashboard', [PanitiaController::class, 'dashboard'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['panitia']],
    ]],

    ['GET', '/api/panitia/events', [PanitiaController::class, 'events'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['panitia']],
    ]],

    ['POST', '/api/panitia/events', [PanitiaController::class, 'createEvent'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['panitia']],
        CsrfMiddleware::class,
    ]],

    ['GET', '/api/panitia/events/{id}', [PanitiaController::class, 'eventDetail'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['panitia']],
    ]],

    ['PUT', '/api/panitia/events/{id}', [PanitiaController::class, 'updateEvent'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['panitia']],
        CsrfMiddleware::class,
    ]],

    ['POST', '/api/panitia/events/{id}', [PanitiaController::class, 'updateEvent'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['panitia']],
        CsrfMiddleware::class,
    ]],

    ['DELETE', '/api/panitia/events/{id}', [PanitiaController::class, 'deleteEvent'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['panitia']],
        CsrfMiddleware::class,
    ]],

    ['GET', '/api/panitia/events/{id}/participants', [PanitiaController::class, 'participants'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['panitia']],
    ]],

    ['POST', '/api/panitia/tickets/verify', [PanitiaController::class, 'verifyTicket'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['panitia']],
        CsrfMiddleware::class,
    ]],

    ['POST', '/api/panitia/tickets/check-in', [PanitiaController::class, 'checkIn'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['panitia']],
        CsrfMiddleware::class,
    ]],
];
