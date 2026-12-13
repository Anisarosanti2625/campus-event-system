<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\Controller;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Models\Event;
use App\Models\Ticket;
use PDOException;
use RuntimeException;

/**
 * REST API for authenticated Panitia features.
 */
final class PanitiaController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $panitiaId = (int) $user['id'];
        $eventModel = new Event();
        $stats = $eventModel->dashboardStats($panitiaId);
        $events = $eventModel->allForPanitia($panitiaId);

        $recent = array_slice($events, 0, 5);

        return $this->success([
            'stats' => [
                ['label' => 'Total Event', 'value' => $stats['total_events'], 'meta' => 'Event yang Anda kelola', 'icon' => 'bi-calendar-event', 'tone' => 'teal'],
                ['label' => 'Tiket Terbit', 'value' => $stats['total_tickets'], 'meta' => 'Total tiket diterbitkan', 'icon' => 'bi-ticket-perforated', 'tone' => 'orange'],
                ['label' => 'Sudah Check-in', 'value' => $stats['total_checked_in'], 'meta' => 'Peserta sudah check-in', 'icon' => 'bi-qr-code-scan', 'tone' => 'success'],
                ['label' => 'Sisa Kuota', 'value' => $stats['remaining_quota'], 'meta' => 'Total sisa kuota', 'icon' => 'bi-box-seam', 'tone' => 'teal'],
            ],
            'recentEvents' => array_map([$this, 'formatEvent'], $recent),
            'events' => array_map([$this, 'formatEvent'], $events),
        ]);
    }

    public function events(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $search = $request->input('q');
        $search = is_string($search) ? trim($search) : '';
        $events = (new Event())->allForPanitia((int) $user['id'], $search);

        return $this->success([
            'events' => array_map([$this, 'formatEvent'], $events),
        ]);
    }

    public function eventDetail(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $eventId = $this->routeId($request);
        if ($eventId === null) {
            return $this->fail('ID event tidak valid.', 400, [], 'INVALID_EVENT_ID');
        }

        $event = (new Event())->findForPanitia($eventId, (int) $user['id']);
        if ($event === null) {
            return $this->fail('Event tidak ditemukan.', 404, [], 'EVENT_NOT_FOUND');
        }

        return $this->success(['event' => $this->formatEvent($event)]);
    }

    public function createEvent(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $validation = $this->validateEventPayload($request);
        if ($validation['errors'] !== []) {
            return $this->fail('Data event tidak valid.', 422, $validation['errors'], 'VALIDATION_ERROR');
        }

        try {
            $id = (new Event())->create($validation['data'], (int) $user['id']);
        } catch (PDOException $exception) {
            return $this->fail('Gagal menyimpan event.', 500, [], 'DB_ERROR');
        }

        $event = (new Event())->findForPanitia($id, (int) $user['id']);

        return $this->success(
            ['event' => $event ? $this->formatEvent($event) : ['id' => $id]],
            'Event berhasil dibuat.',
            201
        );
    }

    public function updateEvent(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $eventId = $this->routeId($request);
        if ($eventId === null) {
            return $this->fail('ID event tidak valid.', 400, [], 'INVALID_EVENT_ID');
        }

        $model = new Event();
        $existing = $model->findForPanitia($eventId, (int) $user['id']);
        if ($existing === null) {
            return $this->fail('Event tidak ditemukan.', 404, [], 'EVENT_NOT_FOUND');
        }

        $validation = $this->validateEventPayload($request);
        if ($validation['errors'] !== []) {
            return $this->fail('Data event tidak valid.', 422, $validation['errors'], 'VALIDATION_ERROR');
        }

        $issued = $model->ticketCount($eventId);
        $newQuota = (int) $validation['data']['quota'];
        if ($newQuota < $issued) {
            return $this->fail(
                'Kuota tidak boleh lebih kecil dari jumlah tiket yang sudah diterbitkan (' . $issued . ').',
                422,
                ['quota' => 'Kuota minimal ' . $issued . ' karena tiket sudah diterbitkan.'],
                'QUOTA_BELOW_ISSUED'
            );
        }

        try {
            $model->update($eventId, (int) $user['id'], $validation['data']);
        } catch (PDOException $exception) {
            // DB CHECK constraint also guards quota >= tickets_issued
            if ((string) $exception->getCode() === '23000') {
                return $this->fail(
                    'Kuota tidak boleh lebih kecil dari jumlah tiket yang sudah diterbitkan.',
                    422,
                    ['quota' => 'Kuota tidak valid terhadap tiket yang sudah diterbitkan.'],
                    'QUOTA_BELOW_ISSUED'
                );
            }
            return $this->fail('Gagal memperbarui event.', 500, [], 'DB_ERROR');
        }

        $event = $model->findForPanitia($eventId, (int) $user['id']);

        return $this->success(
            ['event' => $event ? $this->formatEvent($event) : null],
            'Event berhasil diperbarui.'
        );
    }

    public function deleteEvent(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $eventId = $this->routeId($request);
        if ($eventId === null) {
            return $this->fail('ID event tidak valid.', 400, [], 'INVALID_EVENT_ID');
        }

        try {
            $result = (new Event())->deleteForPanitia($eventId, (int) $user['id']);
        } catch (PDOException $exception) {
            // FK RESTRICT fallback
            if ((string) $exception->getCode() === '23000') {
                return $this->fail('Event tidak dapat dihapus karena sudah memiliki tiket.', 409, [], 'EVENT_HAS_TICKETS');
            }
            return $this->fail('Gagal menghapus event.', 500, [], 'DB_ERROR');
        }

        if (!$result['deleted']) {
            if ($result['reason'] === 'HAS_TICKETS') {
                return $this->fail('Event tidak dapat dihapus karena sudah memiliki tiket.', 409, [], 'EVENT_HAS_TICKETS');
            }
            return $this->fail('Event tidak ditemukan.', 404, [], 'EVENT_NOT_FOUND');
        }

        return $this->success(null, 'Event berhasil dihapus.');
    }

    public function participants(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $eventId = $this->routeId($request);
        if ($eventId === null) {
            return $this->fail('ID event tidak valid.', 400, [], 'INVALID_EVENT_ID');
        }

        $event = (new Event())->findForPanitia($eventId, (int) $user['id']);
        if ($event === null) {
            return $this->fail('Event tidak ditemukan.', 404, [], 'EVENT_NOT_FOUND');
        }

        $tickets = (new Ticket())->forEventOwnedByPanitia($eventId, (int) $user['id']);
        $participants = array_map(static function (array $ticket): array {
            return [
                'id' => (int) $ticket['id'],
                'ticket_code' => (string) $ticket['ticket_code'],
                'status' => (string) $ticket['status'],
                'status_label' => $ticket['status'] === Ticket::STATUS_CHECKED_IN ? 'Sudah Check-in' : 'Belum Check-in',
                'issued_at' => $ticket['issued_at'] === null ? null : (string) $ticket['issued_at'],
                'checked_in_at' => $ticket['checked_in_at'] === null ? null : (string) $ticket['checked_in_at'],
                'participant_name' => (string) $ticket['participant_name'],
                'participant_nim' => (string) ($ticket['participant_nim'] ?? ''),
                'participant_email' => (string) ($ticket['participant_email'] ?? ''),
                'event_name' => (string) $ticket['event_name'],
            ];
        }, $tickets);

        return $this->success([
            'event' => $this->formatEvent($event),
            'participants' => $participants,
        ]);
    }

    public function verifyTicket(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $payload = $this->ticketPayload($request);
        if ($payload['errors'] !== []) {
            return $this->fail('Data verifikasi tidak valid.', 422, $payload['errors'], 'VALIDATION_ERROR');
        }

        $result = (new Ticket())->verifyCodeForPanitiaEvent(
            $payload['ticket_code'],
            $payload['event_id'],
            (int) $user['id']
        );

        $status = $result['ok'] ? 200 : $this->verifyStatus($result['reason'] ?? '');
        return Response::json([
            'success' => (bool) $result['ok'],
            'message' => (string) $result['message'],
            'code' => (string) ($result['reason'] ?? ''),
            'data' => [
                'result' => $result,
            ],
        ], $status)->header(Csrf::HEADER_NAME, Csrf::token());
    }

    public function checkIn(Request $request): Response
    {
        $user = $this->authUser($request);
        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        $payload = $this->ticketPayload($request);
        if ($payload['errors'] !== []) {
            return $this->fail('Data check-in tidak valid.', 422, $payload['errors'], 'VALIDATION_ERROR');
        }

        try {
            $result = (new Ticket())->checkInForPanitiaEvent(
                $payload['ticket_code'],
                $payload['event_id'],
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            return $this->fail('Gagal memproses check-in.', 500, [], 'CHECKIN_ERROR');
        }

        $status = (int) ($result['status'] ?? 500);
        $ok = (bool) ($result['ok'] ?? false);

        $response = [
            'success' => $ok,
            'message' => (string) ($result['message'] ?? 'Terjadi kesalahan.'),
            'code' => (string) ($result['code'] ?? ''),
            'data' => [
                'result' => $result,
            ],
        ];

        return Response::json($response, $status)->header(Csrf::HEADER_NAME, Csrf::token());
    }

    /**
     * @return array{data:array<string,mixed>,errors:array<string,string>}
     */
    private function validateEventPayload(Request $request): array
    {
        $name = $this->trimmed($request, 'name');
        $description = $this->trimmed($request, 'description');
        $location = $this->trimmed($request, 'location');
        $startsAtRaw = $this->trimmed($request, 'starts_at');
        $endsAtRaw = $this->trimmed($request, 'ends_at');
        $quotaRaw = $request->input('quota');

        $errors = [];
        $validator = new Validator([
            'name' => $name,
            'description' => $description,
            'location' => $location,
            'starts_at' => $startsAtRaw,
        ]);
        $validator
            ->required('name', 'Nama event')->string('name', 'Nama event')->max('name', 150, 'Nama event')
            ->required('description', 'Deskripsi')->string('description', 'Deskripsi')
            ->required('location', 'Lokasi')->string('location', 'Lokasi')->max('location', 255, 'Lokasi')
            ->required('starts_at', 'Tanggal mulai')->string('starts_at', 'Tanggal mulai');

        $errors = $validator->errors();

        $startsAt = $this->normalizeDateTime($startsAtRaw);
        if ($startsAtRaw !== '' && $startsAt === null) {
            $errors['starts_at'] = 'Format tanggal mulai tidak valid.';
        }

        $endsAt = null;
        if ($endsAtRaw !== '') {
            $endsAt = $this->normalizeDateTime($endsAtRaw);
            if ($endsAt === null) {
                $errors['ends_at'] = 'Format tanggal selesai tidak valid.';
            }
        }

        if ($startsAt !== null && $endsAt !== null && strtotime($endsAt) < strtotime($startsAt)) {
            $errors['ends_at'] = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';
        }

        $quota = null;
        if ($quotaRaw === null || $quotaRaw === '') {
            $errors['quota'] = 'Kuota wajib diisi.';
        } elseif (is_int($quotaRaw) || (is_string($quotaRaw) && ctype_digit(trim($quotaRaw)))) {
            $quota = (int) $quotaRaw;
            if ($quota < 1) {
                $errors['quota'] = 'Kuota minimal 1.';
            } elseif ($quota > 100000) {
                $errors['quota'] = 'Kuota terlalu besar.';
            }
        } else {
            $errors['quota'] = 'Kuota harus berupa bilangan bulat.';
        }

        return [
            'data' => [
                'name' => $name,
                'description' => $description,
                'location' => $location,
                'starts_at' => $startsAt ?? $startsAtRaw,
                'ends_at' => $endsAt,
                'quota' => $quota ?? 0,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @return array{ticket_code:string,event_id:int,errors:array<string,string>}
     */
    private function ticketPayload(Request $request): array
    {
        $ticketCode = $this->trimmed($request, 'ticket_code');
        $eventIdRaw = $request->input('event_id');
        $errors = [];

        if ($ticketCode === '') {
            $errors['ticket_code'] = 'Kode tiket wajib diisi.';
        } elseif (strlen($ticketCode) > 64) {
            $errors['ticket_code'] = 'Kode tiket tidak valid.';
        }

        $eventId = 0;
        if ($eventIdRaw === null || $eventIdRaw === '') {
            $errors['event_id'] = 'Event wajib dipilih.';
        } elseif (is_int($eventIdRaw) || (is_string($eventIdRaw) && ctype_digit(trim((string) $eventIdRaw)))) {
            $eventId = (int) $eventIdRaw;
            if ($eventId <= 0) {
                $errors['event_id'] = 'Event tidak valid.';
            }
        } else {
            $errors['event_id'] = 'Event tidak valid.';
        }

        return ['ticket_code' => $ticketCode, 'event_id' => $eventId, 'errors' => $errors];
    }

    private function normalizeDateTime(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        // Accept "YYYY-MM-DDTHH:MM" (datetime-local) or "YYYY-MM-DD HH:MM(:SS)"
        $value = str_replace('T', ' ', trim($value));
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value) === 1) {
            $value .= ':00';
        }

        $dt = \DateTime::createFromFormat('Y-m-d H:i:s', $value);
        if ($dt === false) {
            return null;
        }
        $errors = \DateTime::getLastErrors();
        if (is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0)) {
            return null;
        }

        return $dt->format('Y-m-d H:i:s');
    }

    private function trimmed(Request $request, string $key): string
    {
        $value = $request->input($key);
        return is_string($value) ? trim($value) : '';
    }

    private function verifyStatus(string $reason): int
    {
        return match ($reason) {
            'NOT_FOUND' => 404,
            'EVENT_NOT_FOUND' => 404,
            'WRONG_EVENT', 'ALREADY_CHECKED_IN', 'INVALID_STATUS' => 409,
            default => 400,
        };
    }

    /**
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    private function formatEvent(array $event): array
    {
        $startsAt = (string) ($event['starts_at'] ?? '');
        $endsAt = $event['ends_at'] ?? null;
        $quota = (int) ($event['quota'] ?? 0);
        $issued = (int) ($event['tickets_issued'] ?? 0);
        $remaining = max(0, $quota - $issued);

        return [
            'id' => (int) $event['id'],
            'name' => (string) ($event['name'] ?? ''),
            'description' => (string) ($event['description'] ?? ''),
            'location' => (string) ($event['location'] ?? ''),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt === null ? null : (string) $endsAt,
            'date' => $this->formatDate($startsAt),
            'time' => $this->formatTime($startsAt),
            'starts_at_input' => $this->formatDateTimeLocal($startsAt),
            'ends_at_input' => $endsAt === null ? '' : $this->formatDateTimeLocal((string) $endsAt),
            'quota' => $quota,
            'tickets_issued' => $issued,
            'remaining' => $remaining,
            'checked_in_count' => (int) ($event['checked_in_count'] ?? 0),
            'status' => $this->statusLabel($startsAt, $endsAt === null ? null : (string) $endsAt),
            'status_code' => $this->statusCode($startsAt, $endsAt === null ? null : (string) $endsAt),
        ];
    }

    private function formatDate(string $datetime): string
    {
        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }
        $months = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $m = (int) date('n', $ts);
        return date('d', $ts) . ' ' . ($months[$m] ?? date('M', $ts)) . ' ' . date('Y', $ts);
    }

    private function formatTime(string $datetime): string
    {
        $ts = strtotime($datetime);
        return $ts === false ? '' : date('H:i', $ts) . ' WIB';
    }

    private function formatDateTimeLocal(string $datetime): string
    {
        $ts = strtotime($datetime);
        return $ts === false ? '' : date('Y-m-d\TH:i', $ts);
    }

    private function statusLabel(string $startsAt, ?string $endsAt): string
    {
        $now = time();
        $start = strtotime($startsAt);
        $end = $endsAt !== null ? strtotime($endsAt) : false;
        if ($start !== false && $start > $now) {
            return 'Mendatang';
        }
        if ($end !== false && $end < $now) {
            return 'Selesai';
        }
        return 'Aktif';
    }

    private function statusCode(string $startsAt, ?string $endsAt): string
    {
        $now = time();
        $start = strtotime($startsAt);
        $end = $endsAt !== null ? strtotime($endsAt) : false;
        if ($start !== false && $start > $now) {
            return 'upcoming';
        }
        if ($end !== false && $end < $now) {
            return 'past';
        }
        return 'active';
    }

    private function routeId(Request $request): ?int
    {
        $params = $request->attribute('route_params', []);
        $id = is_array($params) ? ($params['id'] ?? null) : null;
        if (is_string($id) && ctype_digit($id) && (int) $id > 0) {
            return (int) $id;
        }
        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function authUser(Request $request): ?array
    {
        $user = $request->attribute('user');
        return is_array($user) ? $user : null;
    }
}
