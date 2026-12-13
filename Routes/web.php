<?php

declare(strict_types=1);

use App\Controllers\Web\PageController;
use App\Middleware\WebAuthMiddleware;
use App\Middleware\WebRoleMiddleware;

/**
 * Web routes for frontend pages.
 *
 * Protected areas use WebAuthMiddleware (redirect anonymous visitors to
 * login) and WebRoleMiddleware (redirect users with the wrong role).
 * Public pages (home, login, register) remain accessible to everyone.
 */
$mahasiswa = [
    WebAuthMiddleware::class,
    [WebRoleMiddleware::class, ['mahasiswa']],
];

$panitia = [
    WebAuthMiddleware::class,
    [WebRoleMiddleware::class, ['panitia']],
];

return [
    ['GET', '/', [PageController::class, 'home']],
    ['GET', '/login', [PageController::class, 'login']],
    ['GET', '/register', [PageController::class, 'register']],

    ['GET', '/mahasiswa/dashboard', [PageController::class, 'mahasiswaDashboard'], $mahasiswa],
    ['GET', '/mahasiswa/events', [PageController::class, 'mahasiswaEvents'], $mahasiswa],
    ['GET', '/mahasiswa/events/detail/{id}', [PageController::class, 'mahasiswaEventDetail'], $mahasiswa],
    ['GET', '/mahasiswa/tickets', [PageController::class, 'mahasiswaTickets'], $mahasiswa],
    ['GET', '/mahasiswa/tickets/{id}/qr', [PageController::class, 'mahasiswaTicketQr'], $mahasiswa],
    ['GET', '/mahasiswa/profile', [PageController::class, 'mahasiswaProfile'], $mahasiswa],

    ['GET', '/panitia/dashboard', [PageController::class, 'panitiaDashboard'], $panitia],
    ['GET', '/panitia/events', [PageController::class, 'panitiaEvents'], $panitia],
    ['GET', '/panitia/events/form', [PageController::class, 'panitiaEventForm'], $panitia],
    ['GET', '/panitia/events/form/{id}', [PageController::class, 'panitiaEventForm'], $panitia],
    ['GET', '/panitia/participants', [PageController::class, 'panitiaParticipants'], $panitia],
    ['GET', '/panitia/participants/{id}', [PageController::class, 'panitiaParticipants'], $panitia],
    ['GET', '/panitia/scan', [PageController::class, 'panitiaScan'], $panitia],
];
