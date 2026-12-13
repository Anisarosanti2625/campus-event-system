<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Controllers\Controller;
use App\Controllers\Api\MahasiswaController;
use App\Controllers\Api\PanitiaController;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/**
 * Browser-facing pages for Campus Event System.
 */
final class PageController extends Controller
{
    public function home(Request $request): Response
    {
        $eventModel = new \App\Models\Event();
        $events = $eventModel->allForMahasiswa();
        $totalTickets = 0;
        $activeEvents = 0;
        foreach ($events as $e) {
            $totalTickets += (int) ($e['tickets_issued'] ?? 0);
            if ((int) ($e['remaining'] ?? 0) > 0) { $activeEvents++; }
        }
        $userCount = 0;
        try {
            $pdo = \App\Core\Database::connection();
            $userCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='mahasiswa'")->fetchColumn();
        } catch (\Throwable $e) {
            $userCount = 0;
        }

        $mapped = [];
        foreach (array_slice($events, 0, 3) as $e) {
            $mapped[] = [
                'id' => (int) $e['id'],
                'name' => (string) $e['name'],
                'category' => 'Event Kampus',
                'date' => date('d M Y', strtotime((string) $e['starts_at'])),
                'time' => date('H:i', strtotime((string) $e['starts_at'])) . ' WIB',
                'location' => (string) $e['location'],
                'quota' => (int) $e['quota'],
                'remaining' => (int) $e['remaining'],
                'price' => 'Gratis',
                'image' => 'https://images.unsplash.com/photo-1540575467063-178a50c2df87?auto=format&fit=crop&w=1200&q=80',
            ];
        }

        return $this->view('home', [
            'title' => 'Beranda',
            'activePage' => 'home',
            'layout' => 'public',
            'events' => $mapped,
            'stats' => [
                ['label' => 'Event Aktif', 'value' => (string) $activeEvents],
                ['label' => 'Mahasiswa Terdaftar', 'value' => (string) $userCount],
                ['label' => 'Tiket Terbit', 'value' => (string) $totalTickets],
            ],
        ]);
    }

    public function login(Request $request): Response
    {
        $user = Auth::user();

        if ($user !== null) {
            return Response::redirect($this->dashboardUrlFor($user));
        }

        return $this->view('auth/login', [
            'title' => 'Masuk',
            'activePage' => 'login',
            'layout' => 'auth',
        ]);
    }

    public function register(Request $request): Response
    {
        $user = Auth::user();

        if ($user !== null) {
            return Response::redirect($this->dashboardUrlFor($user));
        }

        return $this->view('auth/register', [
            'title' => 'Daftar Mahasiswa',
            'activePage' => 'register',
            'layout' => 'auth',
        ]);
    }

    public function mahasiswaDashboard(Request $request): Response
    {
        $data = $this->mahasiswaApiData($request, '/api/mahasiswa/dashboard');

        return $this->view('mahasiswa/dashboard', [
            'title' => 'Dashboard Mahasiswa',
            'activePage' => 'dashboard',
            'layout' => 'mahasiswa',
            'stats' => $data['stats'] ?? [],
            'upcomingEvents' => $data['upcomingEvents'] ?? [],
            'myTickets' => $data['myTickets'] ?? [],
        ]);
    }

    public function mahasiswaEvents(Request $request): Response
    {
        $search = $request->input('q');
        $search = is_string($search) ? trim($search) : '';
        $path = $search !== '' ? '/api/mahasiswa/events?q=' . rawurlencode($search) : '/api/mahasiswa/events';
        $data = $this->mahasiswaApiData($request, $path);

        return $this->view('mahasiswa/events', [
            'title' => 'Jelajah Event',
            'activePage' => 'events',
            'layout' => 'mahasiswa',
            'events' => $data['events'] ?? [],
            'search' => $search,
        ]);
    }

    public function mahasiswaEventDetail(Request $request): Response
    {
        $routeParams = $request->attribute('route_params', []);
        $id = is_array($routeParams) ? ($routeParams['id'] ?? null) : null;

        if (!(is_string($id) && ctype_digit($id) && (int) $id > 0)) {
            return $this->view('mahasiswa/event-not-found', [
                'title' => 'Event Tidak Ditemukan',
                'activePage' => 'events',
                'layout' => 'mahasiswa',
            ], 404);
        }

        $response = $this->mahasiswaApiResponse($request, '/api/mahasiswa/events/' . (int) $id);
        $payload = json_decode($response->body(), true);

        if ($response->status() !== 200 || !is_array($payload) || !is_array($payload['data']['event'] ?? null)) {
            return $this->view('mahasiswa/event-not-found', [
                'title' => 'Event Tidak Ditemukan',
                'activePage' => 'events',
                'layout' => 'mahasiswa',
            ], 404);
        }

        return $this->view('mahasiswa/event-detail', [
            'title' => 'Detail Event',
            'activePage' => 'events',
            'layout' => 'mahasiswa',
            'event' => $payload['data']['event'],
        ]);
    }

    public function mahasiswaTickets(Request $request): Response
    {
        $data = $this->mahasiswaApiData($request, '/api/mahasiswa/tickets');

        return $this->view('mahasiswa/tickets', [
            'title' => 'Tiket Saya',
            'activePage' => 'tickets',
            'layout' => 'mahasiswa',
            'tickets' => $data['tickets'] ?? [],
        ]);
    }

    /**
     * Streams the QR for one ticket as a locally generated SVG.
     *
     * Ownership is enforced with the authenticated user ID, so a Mahasiswa
     * cannot render someone else's ticket code.
     */
    public function mahasiswaTicketQr(Request $request): Response
    {
        $user = Auth::user();

        if ($user === null) {
            return Response::error('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $routeParams = $request->attribute('route_params', []);
        $id = is_array($routeParams) ? ($routeParams['id'] ?? null) : null;

        if (!(is_string($id) && ctype_digit($id) && (int) $id > 0)) {
            return Response::error('Tiket tidak ditemukan.', 404, [], 'TICKET_NOT_FOUND');
        }

        $ticket = (new \App\Models\Ticket())->findForUser((int) $id, (int) $user['id']);

        if ($ticket === null) {
            return Response::error('Tiket tidak ditemukan.', 404, [], 'TICKET_NOT_FOUND');
        }

        try {
            $svg = \App\Core\QrCode::svg((string) $ticket['ticket_code']);
        } catch (\Throwable $exception) {
            return Response::error('QR Code tidak dapat dibuat.', 500, [], 'QR_GENERATION_FAILED');
        }

        return Response::raw($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="ticket-' . (int) $ticket['id'] . '.svg"',
        ]);
    }

    public function mahasiswaProfile(Request $request): Response
    {
        $current = Auth::user();

        if ($current === null) {
            return Response::redirect($this->baseUrl() . '/login');
        }

        $joined = isset($current['created_at'])
            ? date('F Y', strtotime((string) $current['created_at']))
            : '-';

        return $this->view('mahasiswa/profile', [
            'title' => 'Profil Saya',
            'activePage' => 'profile',
            'layout' => 'mahasiswa',
            'user' => [
                'name' => (string) ($current['name'] ?? ''),
                'nim' => (string) ($current['nim'] ?? '-'),
                'email' => (string) ($current['email'] ?? ''),
                'role' => ucfirst(strtolower((string) ($current['role'] ?? 'mahasiswa'))),
                'joined' => $joined,
            ],
        ]);
    }

    public function panitiaDashboard(Request $request): Response
    {
        $data = $this->panitiaApiData($request, '/api/panitia/dashboard');

        return $this->view('panitia/dashboard', [
            'title' => 'Dashboard Panitia',
            'activePage' => 'dashboard',
            'layout' => 'panitia',
            'stats' => $data['stats'] ?? [],
            'recentEvents' => $data['recentEvents'] ?? [],
        ]);
    }

    public function panitiaEvents(Request $request): Response
    {
        $search = $request->input('q');
        $search = is_string($search) ? trim($search) : '';
        $path = $search !== '' ? '/api/panitia/events?q=' . rawurlencode($search) : '/api/panitia/events';
        $data = $this->panitiaApiData($request, $path);

        return $this->view('panitia/events', [
            'title' => 'Kelola Event',
            'activePage' => 'manage-events',
            'layout' => 'panitia',
            'events' => $data['events'] ?? [],
            'search' => $search,
        ]);
    }

    public function panitiaEventForm(Request $request): Response
    {
        $routeParams = $request->attribute('route_params', []);
        $id = is_array($routeParams) ? ($routeParams['id'] ?? null) : null;
        $event = null;
        $isEdit = false;

        if (is_string($id) && ctype_digit($id) && (int) $id > 0) {
            $isEdit = true;
            $response = $this->panitiaApiResponse($request, '/api/panitia/events/' . (int) $id);
            $payload = json_decode($response->body(), true);
            if ($response->status() !== 200 || !is_array($payload) || !is_array($payload['data']['event'] ?? null)) {
                return $this->view('panitia/event-not-found', [
                    'title' => 'Event Tidak Ditemukan',
                    'activePage' => 'manage-events',
                    'layout' => 'panitia',
                ], 404);
            }
            $event = $payload['data']['event'];
        }

        return $this->view('panitia/event-form', [
            'title' => $isEdit ? 'Edit Event' : 'Tambah Event',
            'activePage' => 'manage-events',
            'layout' => 'panitia',
            'event' => $event,
            'isEdit' => $isEdit,
        ]);
    }

    public function panitiaParticipants(Request $request): Response
    {
        $routeParams = $request->attribute('route_params', []);
        $id = is_array($routeParams) ? ($routeParams['id'] ?? null) : null;
        $eventId = is_string($id) && ctype_digit($id) && (int) $id > 0 ? (int) $id : 0;

        $queryEventId = $request->input('event_id');
        if ($eventId === 0 && is_string($queryEventId) && ctype_digit($queryEventId) && (int) $queryEventId > 0) {
            $eventId = (int) $queryEventId;
        }

        $eventsData = $this->panitiaApiData($request, '/api/panitia/events');
        $events = $eventsData['events'] ?? [];

        $participants = [];
        $selectedEvent = null;
        $errorMessage = '';

        if ($eventId > 0) {
            $response = $this->panitiaApiResponse($request, '/api/panitia/events/' . $eventId . '/participants');
            $payload = json_decode($response->body(), true);
            if ($response->status() === 200 && is_array($payload) && is_array($payload['data'] ?? null)) {
                $participants = $payload['data']['participants'] ?? [];
                $selectedEvent = $payload['data']['event'] ?? null;
            } else {
                $errorMessage = is_array($payload) ? (string) ($payload['message'] ?? 'Data peserta tidak dapat dimuat.') : 'Data peserta tidak dapat dimuat.';
            }
        }

        return $this->view('panitia/participants', [
            'title' => 'Data Peserta',
            'activePage' => 'participants',
            'layout' => 'panitia',
            'events' => $events,
            'selectedEventId' => $eventId,
            'selectedEvent' => $selectedEvent,
            'participants' => $participants,
            'errorMessage' => $errorMessage,
        ]);
    }

    public function panitiaScan(Request $request): Response
    {
        $eventsData = $this->panitiaApiData($request, '/api/panitia/events');
        $events = $eventsData['events'] ?? [];
        $eventId = $request->input('event_id');
        $selectedEventId = (is_string($eventId) && ctype_digit($eventId)) ? (int) $eventId : 0;

        return $this->view('panitia/scan', [
            'title' => 'Scan QR Check-in',
            'activePage' => 'scan',
            'layout' => 'panitia',
            'events' => $events,
            'selectedEventId' => $selectedEventId,
        ]);
    }

    private function mahasiswaApiResponse(Request $request, string $path): Response
    {
        $parsedPath = parse_url($path, PHP_URL_PATH);
        $parsedPath = is_string($parsedPath) ? $parsedPath : $path;
        $query = parse_url($path, PHP_URL_QUERY);
        $queryParams = [];

        if (is_string($query)) {
            parse_str($query, $queryParams);
        }

        $apiRequest = Request::create('GET', $parsedPath, [], $queryParams);
        $apiRequest->setAttribute('user', $request->attribute('user'));

        $controller = new MahasiswaController();

        if ($parsedPath === '/api/mahasiswa/dashboard') {
            return $controller->dashboard($apiRequest);
        }

        if ($parsedPath === '/api/mahasiswa/events') {
            return $controller->events($apiRequest);
        }

        if ($parsedPath === '/api/mahasiswa/tickets') {
            return $controller->tickets($apiRequest);
        }

        if (preg_match('#^/api/mahasiswa/events/(\d+)$#', $parsedPath, $matches) === 1) {
            $apiRequest->setAttribute('route_params', ['id' => $matches[1]]);

            return $controller->eventDetail($apiRequest);
        }

        return Response::error('Endpoint tidak ditemukan.', 404, [], 'NOT_FOUND');
    }

    /**
     * @return array<string, mixed>
     */
    private function mahasiswaApiData(Request $request, string $path): array
    {
        $response = $this->mahasiswaApiResponse($request, $path);
        if ($response->status() !== 200) {
            return [];
        }

        $payload = json_decode($response->body(), true);
        if (!is_array($payload) || !is_array($payload['data'] ?? null)) {
            return [];
        }

        return $payload['data'];
    }

    private function panitiaApiResponse(Request $request, string $path): Response
    {
        $parsedPath = parse_url($path, PHP_URL_PATH);
        $parsedPath = is_string($parsedPath) ? $parsedPath : $path;
        $query = parse_url($path, PHP_URL_QUERY);
        $queryParams = [];

        if (is_string($query)) {
            parse_str($query, $queryParams);
        }

        $apiRequest = Request::create('GET', $parsedPath, [], $queryParams);
        $apiRequest->setAttribute('user', $request->attribute('user'));

        $controller = new PanitiaController();

        if ($parsedPath === '/api/panitia/dashboard') {
            return $controller->dashboard($apiRequest);
        }

        if ($parsedPath === '/api/panitia/events') {
            return $controller->events($apiRequest);
        }

        if (preg_match('#^/api/panitia/events/(\d+)$#', $parsedPath, $matches) === 1) {
            $apiRequest->setAttribute('route_params', ['id' => $matches[1]]);
            return $controller->eventDetail($apiRequest);
        }

        if (preg_match('#^/api/panitia/events/(\d+)/participants$#', $parsedPath, $matches) === 1) {
            $apiRequest->setAttribute('route_params', ['id' => $matches[1]]);
            return $controller->participants($apiRequest);
        }

        return Response::error('Endpoint tidak ditemukan.', 404, [], 'NOT_FOUND');
    }

    /**
     * @return array<string, mixed>
     */
    private function panitiaApiData(Request $request, string $path): array
    {
        $response = $this->panitiaApiResponse($request, $path);
        if ($response->status() !== 200) {
            return [];
        }

        $payload = json_decode($response->body(), true);
        if (!is_array($payload) || !is_array($payload['data'] ?? null)) {
            return [];
        }

        return $payload['data'];
    }

    /**
     * @return array<int, array<string, string|int>>
     */
    private function featuredEvents(): array
    {
        return [
            [
                'id' => 1,
                'name' => 'Campus Tech Festival 2026',
                'category' => 'Seminar',
                'date' => '12 Mei 2026',
                'time' => '09:00 WIB',
                'location' => 'Auditorium Utama Kampus',
                'quota' => 150,
                'remaining' => 42,
                'price' => 'Gratis',
                'image' => 'https://images.unsplash.com/photo-1540575467063-178a50c2df87?auto=format&fit=crop&w=1200&q=80',
            ],
            [
                'id' => 2,
                'name' => 'Workshop UI/UX Design Sprint',
                'category' => 'Workshop',
                'date' => '20 Mei 2026',
                'time' => '13:00 WIB',
                'location' => 'Lab Multimedia Lt. 2',
                'quota' => 60,
                'remaining' => 8,
                'price' => 'Gratis',
                'image' => 'https://images.unsplash.com/photo-1515187029135-18ee286d815b?auto=format&fit=crop&w=1200&q=80',
            ],
            [
                'id' => 3,
                'name' => 'Interfaculty E-Sport Championship',
                'category' => 'Kompetisi',
                'date' => '28 Mei 2026',
                'time' => '10:00 WIB',
                'location' => 'Student Center Hall',
                'quota' => 200,
                'remaining' => 0,
                'price' => 'Gratis',
                'image' => 'https://images.unsplash.com/photo-1511512578047-dfb367046420?auto=format&fit=crop&w=1200&q=80',
            ],
        ];
    }
}
