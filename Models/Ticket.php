<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Data access for the tickets table and the ticket claim transaction.
 */
final class Ticket extends Model
{
    public const STATUS_ISSUED = 'issued';
    public const STATUS_CHECKED_IN = 'checked_in';

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.id, t.user_id, t.event_id, t.ticket_code, t.status, t.issued_at, t.checked_in_at,
                    e.name AS event_name, e.location AS event_location, e.starts_at AS event_starts_at,
                    e.ends_at AS event_ends_at
             FROM tickets t
             INNER JOIN events e ON e.id = t.event_id
             WHERE t.user_id = :user_id
             ORDER BY e.starts_at ASC, t.id ASC'
        );
        $stmt->execute(['user_id' => $userId]);
        $rows = $stmt->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForUser(int $ticketId, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT t.id, t.user_id, t.event_id, t.ticket_code, t.status, t.issued_at, t.checked_in_at,
                    e.name AS event_name, e.location AS event_location, e.starts_at AS event_starts_at,
                    e.ends_at AS event_ends_at
             FROM tickets t
             INNER JOIN events e ON e.id = t.event_id
             WHERE t.id = :id AND t.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $ticketId, 'user_id' => $userId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forEventOwnedByPanitia(int $eventId, int $panitiaId): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.id, t.ticket_code, t.status, t.issued_at, t.checked_in_at,
                    u.id AS user_id, u.name AS participant_name, u.nim AS participant_nim, u.email AS participant_email,
                    e.id AS event_id, e.name AS event_name
             FROM tickets t
             INNER JOIN users u ON u.id = t.user_id
             INNER JOIN events e ON e.id = t.event_id
             WHERE t.event_id = :event_id AND e.created_by = :created_by
             ORDER BY t.issued_at DESC, t.id DESC'
        );
        $stmt->execute(['event_id' => $eventId, 'created_by' => $panitiaId]);
        $rows = $stmt->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /**
     * Verify a ticket code for an event owned by the panitia. Read-only.
     *
     * @return array<string, mixed>
     */
    public function verifyCodeForPanitiaEvent(string $ticketCode, int $eventId, int $panitiaId): array
    {
        // Ensure event belongs to panitia
        $eventStmt = $this->db->prepare(
            'SELECT id, name FROM events WHERE id = :id AND created_by = :created_by LIMIT 1'
        );
        $eventStmt->execute(['id' => $eventId, 'created_by' => $panitiaId]);
        $event = $eventStmt->fetch();
        if (!is_array($event)) {
            return ['ok' => false, 'reason' => 'EVENT_NOT_FOUND', 'message' => 'Event tidak ditemukan atau bukan milik Anda.'];
        }

        $stmt = $this->db->prepare(
            'SELECT t.id, t.ticket_code, t.status, t.issued_at, t.checked_in_at, t.event_id,
                    u.name AS participant_name, u.nim AS participant_nim, u.email AS participant_email,
                    e.name AS event_name
             FROM tickets t
             INNER JOIN users u ON u.id = t.user_id
             INNER JOIN events e ON e.id = t.event_id
             WHERE t.ticket_code = :ticket_code
             LIMIT 1'
        );
        $stmt->execute(['ticket_code' => $ticketCode]);
        $ticket = $stmt->fetch();

        if (!is_array($ticket)) {
            return [
                'ok' => false,
                'reason' => 'NOT_FOUND',
                'message' => 'Tiket tidak ditemukan. Pastikan kode QR berasal dari tiket yang valid.',
            ];
        }

        if ((int) $ticket['event_id'] !== $eventId) {
            return [
                'ok' => false,
                'reason' => 'WRONG_EVENT',
                'message' => 'Tiket ini tidak terdaftar pada event yang dipilih.',
                'ticket' => $this->formatVerificationTicket($ticket),
            ];
        }

        if ($ticket['status'] === self::STATUS_CHECKED_IN) {
            return [
                'ok' => false,
                'reason' => 'ALREADY_CHECKED_IN',
                'message' => 'Tiket ini sudah digunakan untuk check-in.',
                'ticket' => $this->formatVerificationTicket($ticket),
            ];
        }

        if ($ticket['status'] !== self::STATUS_ISSUED) {
            return [
                'ok' => false,
                'reason' => 'INVALID_STATUS',
                'message' => 'Status tiket tidak valid untuk check-in.',
                'ticket' => $this->formatVerificationTicket($ticket),
            ];
        }

        return [
            'ok' => true,
            'reason' => 'VALID',
            'message' => 'Tiket valid. Peserta dapat melakukan check-in.',
            'ticket' => $this->formatVerificationTicket($ticket),
        ];
    }

    /**
     * Atomically check in a ticket for an event owned by the panitia.
     *
     * @return array<string, mixed>
     */
    public function checkInForPanitiaEvent(string $ticketCode, int $eventId, int $panitiaId): array
    {
        try {
            $this->db->beginTransaction();

            $eventStmt = $this->db->prepare(
                'SELECT id, name FROM events WHERE id = :id AND created_by = :created_by LIMIT 1 FOR UPDATE'
            );
            $eventStmt->execute(['id' => $eventId, 'created_by' => $panitiaId]);
            $event = $eventStmt->fetch();
            if (!is_array($event)) {
                $this->db->rollBack();
                return ['ok' => false, 'code' => 'EVENT_NOT_FOUND', 'status' => 404, 'message' => 'Event tidak ditemukan atau bukan milik Anda.'];
            }

            $stmt = $this->db->prepare(
                'SELECT t.id, t.ticket_code, t.status, t.issued_at, t.checked_in_at, t.event_id,
                        u.name AS participant_name, u.nim AS participant_nim, u.email AS participant_email,
                        e.name AS event_name
                 FROM tickets t
                 INNER JOIN users u ON u.id = t.user_id
                 INNER JOIN events e ON e.id = t.event_id
                 WHERE t.ticket_code = :ticket_code
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmt->execute(['ticket_code' => $ticketCode]);
            $ticket = $stmt->fetch();

            if (!is_array($ticket)) {
                $this->db->rollBack();
                return ['ok' => false, 'code' => 'NOT_FOUND', 'status' => 404, 'message' => 'Tiket tidak ditemukan. Pastikan kode QR berasal dari tiket yang valid.'];
            }

            if ((int) $ticket['event_id'] !== $eventId) {
                $this->db->rollBack();
                return [
                    'ok' => false,
                    'code' => 'WRONG_EVENT',
                    'status' => 409,
                    'message' => 'Tiket ini tidak terdaftar pada event yang dipilih.',
                    'ticket' => $this->formatVerificationTicket($ticket),
                ];
            }

            if ($ticket['status'] === self::STATUS_CHECKED_IN) {
                $this->db->rollBack();
                return [
                    'ok' => false,
                    'code' => 'ALREADY_CHECKED_IN',
                    'status' => 409,
                    'message' => 'Tiket ini sudah digunakan untuk check-in.',
                    'ticket' => $this->formatVerificationTicket($ticket),
                ];
            }

            if ($ticket['status'] !== self::STATUS_ISSUED) {
                $this->db->rollBack();
                return [
                    'ok' => false,
                    'code' => 'INVALID_STATUS',
                    'status' => 409,
                    'message' => 'Status tiket tidak valid untuk check-in.',
                    'ticket' => $this->formatVerificationTicket($ticket),
                ];
            }

            $update = $this->db->prepare(
                "UPDATE tickets
                 SET status = :checked_in, checked_in_at = NOW()
                 WHERE id = :id AND status = :issued"
            );
            $update->execute([
                'checked_in' => self::STATUS_CHECKED_IN,
                'issued' => self::STATUS_ISSUED,
                'id' => (int) $ticket['id'],
            ]);

            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'code' => 'CHECK_IN_CONFLICT', 'status' => 409, 'message' => 'Tiket tidak dapat di-check-in. Muat ulang dan coba lagi.'];
            }

            $this->db->commit();

            $freshStmt = $this->db->prepare(
                'SELECT t.id, t.ticket_code, t.status, t.issued_at, t.checked_in_at, t.event_id,
                        u.name AS participant_name, u.nim AS participant_nim, u.email AS participant_email,
                        e.name AS event_name
                 FROM tickets t
                 INNER JOIN users u ON u.id = t.user_id
                 INNER JOIN events e ON e.id = t.event_id
                 WHERE t.id = :id
                 LIMIT 1'
            );
            $freshStmt->execute(['id' => (int) $ticket['id']]);
            $fresh = $freshStmt->fetch();

            return [
                'ok' => true,
                'code' => 'CHECKED_IN',
                'status' => 200,
                'message' => 'Check-in berhasil. Tiket telah ditandai sudah digunakan.',
                'ticket' => is_array($fresh) ? $this->formatVerificationTicket($fresh) : $this->formatVerificationTicket($ticket),
            ];
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array<string, mixed>
     */
    private function formatVerificationTicket(array $ticket): array
    {
        return [
            'id' => (int) $ticket['id'],
            'ticket_code' => (string) $ticket['ticket_code'],
            'status' => (string) $ticket['status'],
            'status_label' => $ticket['status'] === self::STATUS_CHECKED_IN ? 'Sudah Check-in' : 'Belum Check-in',
            'issued_at' => $ticket['issued_at'] === null ? null : (string) $ticket['issued_at'],
            'checked_in_at' => $ticket['checked_in_at'] === null ? null : (string) $ticket['checked_in_at'],
            'event_id' => (int) ($ticket['event_id'] ?? 0),
            'event_name' => (string) ($ticket['event_name'] ?? ''),
            'participant_name' => (string) ($ticket['participant_name'] ?? ''),
            'participant_nim' => (string) ($ticket['participant_nim'] ?? ''),
            'participant_email' => (string) ($ticket['participant_email'] ?? ''),
        ];
    }

    /**
     * Claims a ticket for an event with row-level locking and duplicate protection.
     *
     * @return array{status:string,ticket?:array<string,mixed>,message?:string}
     */
    public function claim(int $userId, int $eventId): array
    {
        $this->db->beginTransaction();

        try {
            $eventStmt = $this->db->prepare(
                'SELECT id, name, location, starts_at, ends_at, quota, tickets_issued
                 FROM events
                 WHERE id = :id
                 LIMIT 1
                 FOR UPDATE'
            );
            $eventStmt->execute(['id' => $eventId]);
            $event = $eventStmt->fetch();

            if (!is_array($event)) {
                $this->db->rollBack();
                return ['status' => 'not_found'];
            }

            $existingStmt = $this->db->prepare(
                'SELECT id
                 FROM tickets
                 WHERE user_id = :user_id AND event_id = :event_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $existingStmt->execute(['user_id' => $userId, 'event_id' => $eventId]);
            $existing = $existingStmt->fetch();

            if (is_array($existing)) {
                $this->db->rollBack();
                return ['status' => 'duplicate'];
            }

            $quota = (int) $event['quota'];
            $issued = (int) $event['tickets_issued'];

            if ($issued >= $quota) {
                $this->db->rollBack();
                return ['status' => 'full'];
            }

            $ticketCode = $this->generateUniqueCode();
            $now = date('Y-m-d H:i:s');

            $insertStmt = $this->db->prepare(
                'INSERT INTO tickets (user_id, event_id, ticket_code, status, issued_at, checked_in_at)
                 VALUES (:user_id, :event_id, :ticket_code, :status, :issued_at, NULL)'
            );
            $insertStmt->execute([
                'user_id' => $userId,
                'event_id' => $eventId,
                'ticket_code' => $ticketCode,
                'status' => self::STATUS_ISSUED,
                'issued_at' => $now,
            ]);

            $ticketId = (int) $this->db->lastInsertId();

            $updateStmt = $this->db->prepare(
                'UPDATE events
                 SET tickets_issued = tickets_issued + 1
                 WHERE id = :id AND tickets_issued < quota'
            );
            $updateStmt->execute(['id' => $eventId]);

            if ($updateStmt->rowCount() !== 1) {
                $this->db->rollBack();
                return ['status' => 'full'];
            }

            $this->db->commit();

            return [
                'status' => 'success',
                'ticket' => [
                    'id' => $ticketId,
                    'user_id' => $userId,
                    'event_id' => $eventId,
                    'ticket_code' => $ticketCode,
                    'status' => self::STATUS_ISSUED,
                    'issued_at' => $now,
                    'checked_in_at' => null,
                    'event_name' => (string) $event['name'],
                    'event_location' => (string) $event['location'],
                    'event_starts_at' => (string) $event['starts_at'],
                    'event_ends_at' => $event['ends_at'] === null ? null : (string) $event['ends_at'],
                ],
            ];
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            if ($this->isDuplicateTicketError($exception)) {
                return ['status' => 'duplicate'];
            }

            throw $exception;
        } catch (RuntimeException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    private function generateUniqueCode(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = 'CES-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(6)));
            $stmt = $this->db->prepare('SELECT id FROM tickets WHERE ticket_code = :ticket_code LIMIT 1');
            $stmt->execute(['ticket_code' => $code]);

            if ($stmt->fetch() === false) {
                return $code;
            }
        }

        throw new RuntimeException('Gagal membuat kode tiket unik.');
    }

    private function isDuplicateTicketError(PDOException $exception): bool
    {
        if ((string) $exception->getCode() !== '23000') {
            return false;
        }

        $message = $exception->getMessage();

        return str_contains($message, 'uq_tickets_user_event')
            || str_contains($message, 'uq_tickets_code')
            || str_contains($message, 'Duplicate entry');
    }

    /**
     * @return array{ok:false,code:string,status:int,message:string}
     */
    private function failResult(string $code, int $status, string $message): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'status' => $status,
            'message' => $message,
        ];
    }
}
