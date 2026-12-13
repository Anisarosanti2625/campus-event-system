<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\Controller;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\User;
use RuntimeException;

/**
 * REST API for authenticated Mahasiswa features.
 */
final class MahasiswaController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $events = (new Event())->allForMahasiswa();
        $tickets = (new Ticket())->forUser((int) $user['id']);

        $availableEvents = 0;
        foreach ($events as $event) {
            if ((int) $event['remaining'] > 0) {
                $availableEvents++;
            }
        }

        $checkedIn = 0;
        foreach ($tickets as $ticket) {
            if ($ticket['status'] === Ticket::STATUS_CHECKED_IN) {
                $checkedIn++;
            }
        }

        return $this->success([
            'user' => User::publicData($user),
            'stats' => [
                ['label' => 'Event Tersedia', 'value' => $availableEvents, 'meta' => 'Event dengan tiket tersedia', 'icon' => 'bi-calendar-event', 'tone' => 'teal'],
                ['label' => 'Tiket Saya', 'value' => count($tickets), 'meta' => 'Total tiket yang dimiliki', 'icon' => 'bi-ticket-perforated', 'tone' => 'orange'],
                ['label' => 'Check-in Selesai', 'value' => $checkedIn, 'meta' => 'Tiket sudah check-in', 'icon' => 'bi-patch-check', 'tone' => 'success'],
            ],
            'upcomingEvents' => array_map([$this, 'eventData'], array_slice($events, 0, 2)),
            'myTickets' => array_map([$this, 'dashboardTicketData'], array_slice($tickets, 0, 3)),
        ]);
    }

    public function events(Request $request): Response
    {
        $this->authUser($request);

        $search = $request->input('q');
        $search = is_string($search) ? trim($search) : '';

        $events = (new Event())->allForMahasiswa($search);

        return $this->success([
            'events' => array_map([$this, 'eventData'], $events),
            'search' => $search,
        ]);
    }

    public function eventDetail(Request $request): Response
    {
        $this->authUser($request);

        $id = $this->positiveInt($request->attribute('route_params')['id'] ?? null);
        if ($id === null) {
            return $this->fail('ID event tidak valid.', 400, [], 'VALIDATION_ERROR');
        }

        $event = (new Event())->findForMahasiswa($id);
        if ($event === null) {
            return $this->fail('Event tidak ditemukan.', 404, [], 'EVENT_NOT_FOUND');
        }

        $user = $this->authUser($request);
        $claimed = false;
        if ($user !== null) {
            $tickets = (new Ticket())->forUser((int) $user['id']);
            foreach ($tickets as $ticket) {
                if ((int) $ticket['event_id'] === $id) {
                    $claimed = true;
                    break;
                }
            }
        }

        $data = $this->eventData($event);
        $data['claimed'] = $claimed;

        return $this->success(['event' => $data]);
    }

    public function tickets(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $tickets = (new Ticket())->forUser((int) $user['id']);

        return $this->success([
            'tickets' => array_map([$this, 'ticketData'], $tickets),
        ]);
    }

    public function claimTicket(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $eventId = $this->positiveInt($request->input('event_id'));
        if ($eventId === null) {
            return $this->fail('Event tidak valid.', 422, [], 'VALIDATION_ERROR');
        }

        try {
            $result = (new Ticket())->claim((int) $user['id'], $eventId);
        } catch (RuntimeException $exception) {
            return $this->fail('Gagal memproses klaim tiket. Silakan coba lagi.', 500, [], 'TICKET_CLAIM_FAILED');
        }

        switch ($result['status']) {
            case 'success':
                return $this->success([
                    'ticket' => $result['ticket'],
                    'csrf_token' => Csrf::token(),
                ], 'Tiket berhasil diklaim.');

            case 'duplicate':
                return $this->fail('Kamu sudah memiliki tiket untuk event ini.', 409, [], 'TICKET_ALREADY_CLAIMED');

            case 'full':
                return $this->fail('Kuota tiket event ini sudah habis.', 409, [], 'QUOTA_EXHAUSTED');

            case 'not_found':
                return $this->fail('Event tidak ditemukan.', 404, [], 'EVENT_NOT_FOUND');

            default:
                return $this->fail('Gagal memproses klaim tiket. Silakan coba lagi.', 500, [], 'TICKET_CLAIM_FAILED');
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function authUser(Request $request): ?array
    {
        /** @var array<string, mixed>|null $user */
        $user = $request->attribute('user');

        if (is_array($user)) {
            return $user;
        }

        return null;
    }

    private function positiveInt(mixed $value): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    private function eventData(array $event): array
    {
        $remaining = max(0, (int) $event['remaining']);
        $quota = (int) $event['quota'];

        return [
            'id' => (int) $event['id'],
            'name' => (string) $event['name'],
            'description' => (string) ($event['description'] ?? ''),
            'location' => (string) $event['location'],
            'starts_at' => (string) $event['starts_at'],
            'ends_at' => $event['ends_at'] === null ? null : (string) $event['ends_at'],
            'date' => $this->formatDate((string) $event['starts_at']),
            'time' => $this->formatTime((string) $event['starts_at']),
            'quota' => $quota,
            'tickets_issued' => (int) $event['tickets_issued'],
            'remaining' => $remaining,
            'status' => $remaining > 0 ? 'Tersedia' : 'Kuota Habis',
            'organizer' => (string) ($event['organizer_name'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array<string, mixed>
     */
    private function ticketData(array $ticket): array
    {
        $status = (string) $ticket['status'];

        return [
            'id' => (int) $ticket['id'],
            'code' => (string) $ticket['ticket_code'],
            'event' => (string) $ticket['event_name'],
            'event_id' => (int) $ticket['event_id'],
            'date' => $this->formatDateTime((string) $ticket['event_starts_at']),
            'location' => (string) $ticket['event_location'],
            'status' => $status === Ticket::STATUS_CHECKED_IN ? 'Sudah Check-in' : 'Belum Check-in',
            'status_code' => $status,
            'statusClass' => $status === Ticket::STATUS_CHECKED_IN ? 'status-done' : 'status-open',
            'issued_at' => (string) $ticket['issued_at'],
            'checked_in_at' => $ticket['checked_in_at'] === null ? null : (string) $ticket['checked_in_at'],
        ];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array<string, mixed>
     */
    private function dashboardTicketData(array $ticket): array
    {
        $status = (string) $ticket['status'];

        return [
            'code' => (string) $ticket['ticket_code'],
            'event' => (string) $ticket['event_name'],
            'date' => $this->formatDate((string) $ticket['event_starts_at']),
            'status' => $status === Ticket::STATUS_CHECKED_IN ? 'Sudah Check-in' : 'Belum Check-in',
            'statusClass' => $status === Ticket::STATUS_CHECKED_IN ? 'status-done' : 'status-open',
        ];
    }

    private function formatDate(string $datetime): string
    {
        $timestamp = strtotime($datetime);

        return $timestamp === false ? $datetime : date('d M Y', $timestamp);
    }

    private function formatTime(string $datetime): string
    {
        $timestamp = strtotime($datetime);

        return $timestamp === false ? '' : date('H:i', $timestamp) . ' WIB';
    }

    private function formatDateTime(string $datetime): string
    {
        $timestamp = strtotime($datetime);

        return $timestamp === false ? $datetime : date('d M Y, H:i', $timestamp) . ' WIB';
    }
}
