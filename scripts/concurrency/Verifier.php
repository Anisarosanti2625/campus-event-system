<?php

declare(strict_types=1);

namespace CampusEvent\Concurrency;

/**
 * Read-only verification of the claim results, test database rows, and the
 * real website pages (Tiket Saya / Data Peserta / QR).
 */
final class Verifier
{
    public function __construct(
        private readonly Database $database,
        private readonly TestSession $session,
        private readonly HttpRunner $http
    ) {
    }

    /**
     * @param array{requests:array<int,array<string,mixed>>,max_in_flight:int,wall_time_ms:float,batches:int,concurrency:int} $claims
     * @param array<string, mixed> $probes
     * @param array<int, array<string, mixed>> $studentStates
     * @param array<string, mixed>|null $panitiaState
     * @return array<string, mixed>
     */
    public function verify(
        array $claims,
        array $probes,
        array $studentStates,
        ?array $panitiaState
    ): array {
        $manifest = $this->session->manifest();
        $event = is_array($manifest['event'] ?? null) ? $manifest['event'] : [];
        $students = is_array($manifest['students'] ?? null) ? $manifest['students'] : [];
        $config = is_array($manifest['config'] ?? null) ? $manifest['config'] : [];
        $eventId = (int) ($event['id'] ?? 0);
        $quota = (int) ($event['quota'] ?? 0);
        $requests = (int) ($config['requests'] ?? count($claims['requests']));
        $studentIds = array_values(array_map(
            static fn (array $student): int => (int) $student['id'],
            $students
        ));

        $requestRows = $claims['requests'];
        $successRows = array_values(array_filter($requestRows, static fn (array $row): bool => $row['success'] === true));
        $quotaRows = array_values(array_filter(
            $requestRows,
            static fn (array $row): bool => $row['status'] === 409 && $row['code'] === 'QUOTA_EXHAUSTED'
        ));
        $duplicateRows = array_values(array_filter(
            $requestRows,
            static fn (array $row): bool => $row['status'] === 409 && $row['code'] === 'TICKET_ALREADY_CLAIMED'
        ));
        $unexpectedRows = array_values(array_filter(
            $requestRows,
            static fn (array $row): bool => $row['success'] !== true
                && !($row['status'] === 409 && in_array($row['code'], ['QUOTA_EXHAUSTED', 'TICKET_ALREADY_CLAIMED'], true))
        ));

        $tickets = $this->database->fetchAll(
            'SELECT t.id, t.user_id, t.event_id, t.ticket_code, t.status, t.issued_at,
                    u.nim, u.email, u.name
             FROM tickets t
             INNER JOIN users u ON u.id = t.user_id
             WHERE t.event_id = :event_id
             ORDER BY t.id ASC',
            ['event_id' => $eventId]
        );
        $eventRow = $this->database->fetchOne(
            'SELECT id, created_by, name, quota, tickets_issued FROM events WHERE id = :id',
            ['id' => $eventId]
        );

        $ticketCodes = array_map(static fn (array $ticket): string => (string) $ticket['ticket_code'], $tickets);
        $ticketUserIds = array_map(static fn (array $ticket): int => (int) $ticket['user_id'], $tickets);
        $successCodes = array_map(static fn (array $row): string => (string) $row['ticket_code'], $successRows);
        $successUserIds = array_map(static fn (array $row): int => (int) $row['user_id'], $successRows);

        sort($ticketCodes);
        sort($successCodes);
        sort($ticketUserIds);
        sort($successUserIds);

        $duplicateGroups = (int) $this->database->scalar(
            'SELECT COUNT(*) FROM (
                SELECT user_id, event_id FROM tickets
                WHERE event_id = :event_id
                GROUP BY user_id, event_id
                HAVING COUNT(*) > 1
             ) AS duplicate_groups',
            ['event_id' => $eventId]
        );
        $distinctUsers = (int) $this->database->scalar(
            'SELECT COUNT(DISTINCT user_id) FROM tickets WHERE event_id = :event_id',
            ['event_id' => $eventId]
        );
        $distinctCodes = count(array_unique($ticketCodes));
        $issued = (int) ($eventRow['tickets_issued'] ?? 0);
        $eventQuota = (int) ($eventRow['quota'] ?? $quota);
        $nonTestUserTickets = 0;
        $ticketsOutsideEvent = 0;

        if ($studentIds !== []) {
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));

            $nonTestUserTickets = (int) $this->database->scalar(
                'SELECT COUNT(*) FROM tickets
                 WHERE event_id = ? AND user_id NOT IN (' . $placeholders . ')',
                array_merge([$eventId], $studentIds)
            );
            $ticketsOutsideEvent = (int) $this->database->scalar(
                'SELECT COUNT(*) FROM tickets
                 WHERE user_id IN (' . $placeholders . ') AND event_id <> ?',
                array_merge($studentIds, [$eventId])
            );
        }

        $expectedSuccess = min($requests, $quota);
        $latencies = array_map(static fn (array $row): float => (float) $row['latency_ms'], $requestRows);
        $latency = $this->latencies($latencies);

        $httpSummary = [
            'total_requests' => count($requestRows),
            'success' => count($successRows),
            'quota_rejected' => count($quotaRows),
            'duplicate_rejected' => count($duplicateRows),
            'unexpected' => count($unexpectedRows),
            'max_in_flight' => (int) $claims['max_in_flight'],
            'batches' => (int) $claims['batches'],
            'concurrency' => (int) $claims['concurrency'],
            'wall_time_ms' => (float) $claims['wall_time_ms'],
            'latency_ms' => $latency,
            'unexpected_samples' => array_slice(array_map(
                static fn (array $row): array => [
                    'index' => $row['index'],
                    'status' => $row['status'],
                    'code' => $row['code'],
                    'error' => $row['error'],
                ],
                $unexpectedRows
            ), 0, 10),
        ];

        $dbAssertions = [
            'event_id' => $eventId,
            'event_exists' => $eventRow !== null,
            'event_owned_by_test_panitia' => $eventRow !== null
                && (int) $eventRow['created_by'] === (int) ($manifest['panitia']['id'] ?? 0),
            'tickets_in_event' => count($tickets),
            'distinct_users_in_event' => $distinctUsers,
            'duplicate_user_groups' => $duplicateGroups,
            'total_ticket_codes' => count($ticketCodes),
            'distinct_ticket_codes' => $distinctCodes,
            'quota' => $eventQuota,
            'tickets_issued_column' => $issued,
            'issued_equals_actual' => $issued === count($tickets),
            'no_overselling_count' => count($tickets) <= $eventQuota,
            'no_overselling_column' => $issued <= $eventQuota,
            'no_duplicate_users' => $duplicateGroups === 0,
            'no_duplicate_codes' => count($ticketCodes) === $distinctCodes,
            'distinct_users_equal_tickets' => $distinctUsers === count($tickets),
            'tickets_from_non_test_users' => $nonTestUserTickets,
            'tickets_from_test_users_outside_event' => $ticketsOutsideEvent,
            'response_ticket_codes_match_db' => $successCodes === $ticketCodes,
            'response_ticket_users_match_db' => $successUserIds === $ticketUserIds,
            'all_tickets_belong_to_seeded_students' => $nonTestUserTickets === 0,
            'test_students_have_no_other_tickets' => $ticketsOutsideEvent === 0,
        ];

        $integration = $this->verifyWebsite(
            $eventId,
            (string) ($eventRow['name'] ?? ''),
            $tickets,
            $studentStates,
            $panitiaState
        );

        $criteria = [];
        $add = static function (
            string $id,
            string $description,
            string $expected,
            mixed $actual,
            bool $pass
        ) use (&$criteria): void {
            $criteria[] = [
                'id' => $id,
                'description' => $description,
                'expected' => $expected,
                'actual' => $actual,
                'pass' => $pass,
            ];
        };

        $add('total_requests', 'Jumlah permintaan klaim', (string) $requests, count($requestRows), count($requestRows) === $requests);
        $add(
            'true_concurrency',
            'Permintaan dikirim bersamaan',
            '>= ' . min($requests, 90),
            $claims['max_in_flight'],
            (int) $claims['max_in_flight'] >= min($requests, 90)
        );
        $add('success_exact', 'Jumlah klaim berhasil', (string) $expectedSuccess, count($successRows), count($successRows) === $expectedSuccess);
        $add(
            'quota_rejected_exact',
            'Jumlah klaim ditolak karena kuota',
            (string) ($requests - $expectedSuccess),
            count($quotaRows),
            count($quotaRows) === ($requests - $expectedSuccess)
        );
        $add('main_phase_no_duplicate', 'Tidak ada duplikasi pada fase utama (semua user berbeda)', '0', count($duplicateRows), count($duplicateRows) === 0);
        $add('no_unexpected', 'Tidak ada respons error tak terduga', '0', count($unexpectedRows), count($unexpectedRows) === 0);
        $add('db_no_duplicate_users', 'Tidak ada tiket ganda per Mahasiswa/event', '0 grup', $duplicateGroups, $duplicateGroups === 0);
        $add('db_unique_codes', 'Kode tiket unik', count($ticketCodes) . '/' . count($ticketCodes), $distinctCodes . '/' . count($ticketCodes), count($ticketCodes) === $distinctCodes);
        $add('db_no_overselling', 'Jumlah tiket tidak melebihi kuota', 'tickets <= quota', count($tickets) . ' <= ' . $eventQuota, count($tickets) <= $eventQuota);
        $add('db_counter_consistent', 'Counter tickets_issued konsisten', 'issued == tickets', $issued . ' == ' . count($tickets), $issued === count($tickets));
        $add('db_scoped_to_test_users', 'Tiket event hanya milik mahasiswa uji', '0 tiket user lain', $nonTestUserTickets, $nonTestUserTickets === 0);
        $add('db_response_matches', 'Kode tiket respons API sama dengan database', 'identik', $successCodes === $ticketCodes ? 'identik' : 'berbeda', $successCodes === $ticketCodes);
        $add('integration_api_tickets', 'Setiap pemenang melihat tepat satu tiket di API Tiket Saya', 'setiap pemenang melihat tepat 1 tiket miliknya', $integration['student_api']['summary'], $integration['student_api']['pass']);
        $add('integration_page_tickets', 'Setiap halaman Tiket Saya hanya menampilkan tiket pemiliknya', 'setiap pemenang melihat tepat 1 tiket miliknya', $integration['student_page']['summary'], $integration['student_page']['pass']);
        $add('integration_qr', 'QR tiket dapat dirender', 'HTTP 200 image/svg+xml', $integration['qr']['summary'], $integration['qr']['pass']);
        $add('integration_participants_api', 'Peserta muncul di API Panitia', 'jumlah peserta == tiket', $integration['panitia_api']['summary'], $integration['panitia_api']['pass']);
        $add('integration_page_participants', 'Peserta muncul di halaman Data Peserta', 'HTTP 200 + nama event/peserta', $integration['panitia_page']['summary'], $integration['panitia_page']['pass']);

        if (($probes['enabled'] ?? false) === true) {
            $winnerProbe = is_array($probes['winner'] ?? null) ? $probes['winner'] : [];
            $loserProbe = is_array($probes['loser'] ?? null) ? $probes['loser'] : [];

            $add(
                'probe_winner_duplicate',
                'Pemenang yang mengklaim ulang ditolak sebagai duplikat',
                count($successRows) . '/' . count($successRows),
                (int) ($winnerProbe['rejected_as_duplicate'] ?? 0) . '/' . (int) ($winnerProbe['attempted'] ?? 0),
                (int) ($winnerProbe['attempted'] ?? 0) === count($successRows)
                    && (int) ($winnerProbe['rejected_as_duplicate'] ?? 0) === (int) ($winnerProbe['attempted'] ?? 0)
            );

            if (($loserProbe['attempted'] ?? 0) === 0) {
                $add('probe_loser_quota', 'Klaim ulang peserta kalah ditolak karena kuota', 'tidak ada peserta kalah (kuota >= permintaan)', 'dilewati', true);
            } else {
                $add(
                    'probe_loser_quota',
                    'Klaim ulang peserta kalah ditolak karena kuota',
                    '409 QUOTA_EXHAUSTED',
                    (string) ($loserProbe['status'] ?? '') . ' ' . (string) ($loserProbe['code'] ?? ''),
                    ($loserProbe['status'] ?? 0) === 409 && ($loserProbe['code'] ?? '') === 'QUOTA_EXHAUSTED'
                );
            }
        }

        $overallPass = true;

        foreach ($criteria as $criterion) {
            if ($criterion['pass'] !== true) {
                $overallPass = false;
                break;
            }
        }

        return [
            'task' => 'Concurrency CLI',
            'scenario' => $requests . ' permintaan klaim bersamaan dengan kuota ' . $quota,
            'generated_at' => gmdate('c'),
            'session_id' => $this->session->id(),
            'environment' => [
                'php' => PHP_VERSION,
                'database' => $this->database->version(),
                'database_name' => $this->database->name(),
                'app_url' => $this->http->baseUrl(),
                'http_client' => 'PHP curl_multi',
            ],
            'config' => [
                'requests' => $requests,
                'quota' => $quota,
                'expected_success' => $expectedSuccess,
                'expected_quota_rejected' => $requests - $expectedSuccess,
            ],
            'event' => [
                'id' => $eventId,
                'name' => (string) ($event['name'] ?? ''),
                'quota' => $eventQuota,
                'tickets_issued' => $issued,
                'created_by' => (int) ($eventRow['created_by'] ?? 0),
            ],
            'http_summary' => $httpSummary,
            'probes' => $probes,
            'db_assertions' => $dbAssertions,
            'integration' => $integration,
            'criteria' => $criteria,
            'overall_pass' => $overallPass,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $tickets
     * @param array<int, array<string, mixed>> $studentStates
     * @param array<string, mixed>|null $panitiaState
     * @return array<string, mixed>
     */
    private function verifyWebsite(
        int $eventId,
        string $eventName,
        array $tickets,
        array $studentStates,
        ?array $panitiaState
    ): array {
        $winner = null;
        $winnerState = null;

        foreach ($tickets as $ticket) {
            $userId = (int) $ticket['user_id'];

            foreach ($studentStates as $state) {
                if ((int) ($state['user_id'] ?? 0) === $userId) {
                    $winner = $ticket;
                    $winnerState = $state;
                    break 2;
                }
            }
        }

        $result = [
            'student_api' => ['pass' => false, 'summary' => 'belum diverifikasi'],
            'student_page' => ['pass' => false, 'summary' => 'belum diverifikasi'],
            'qr' => ['pass' => false, 'summary' => 'belum diverifikasi'],
            'panitia_api' => ['pass' => false, 'summary' => 'belum diverifikasi'],
            'panitia_page' => ['pass' => false, 'summary' => 'belum diverifikasi'],
        ];

        if (!is_array($winner) || !is_array($winnerState)) {
            $result['student_api']['summary'] = 'tidak ada pemenang untuk diverifikasi';

            return $result;
        }

        $ticketId = (int) $winner['id'];
        $studentAccountResults = [];

        foreach ($tickets as $ticketRow) {
            $ticketState = null;
            foreach ($studentStates as $state) {
                if ((int) ($state['user_id'] ?? 0) === (int) $ticketRow['user_id']) {
                    $ticketState = $state;
                    break;
                }
            }

            $expectedTicketCode = (string) $ticketRow['ticket_code'];
            $apiStatus = null;
            $apiTicketCount = 0;
            $apiPass = false;
            $pageStatus = null;
            $pageTicketCount = 0;
            $pagePass = false;

            if (!is_array($ticketState)) {
                $studentAccountResults[] = [
                    'nim' => (string) $ticketRow['nim'],
                    'ticket_code' => $expectedTicketCode,
                    'api_status' => $apiStatus,
                    'api_ticket_count' => $apiTicketCount,
                    'api_pass' => $apiPass,
                    'page_status' => $pageStatus,
                    'page_ticket_count' => $pageTicketCount,
                    'page_pass' => $pagePass,
                ];
                continue;
            }

            $studentTickets = $this->http->request('GET', '/api/mahasiswa/tickets', [
                'accept' => 'application/json',
                'cookie' => (string) $ticketState['cookie'],
                'csrf' => (string) $ticketState['csrf'],
            ]);
            $apiStatus = $studentTickets->status;
            $studentTicketsData = $studentTickets->data();
            $apiCodes = [];

            foreach ((array) ($studentTicketsData['tickets'] ?? []) as $apiTicket) {
                if (is_array($apiTicket) && isset($apiTicket['code'])) {
                    $apiCodes[] = (string) $apiTicket['code'];
                }
            }

            $apiTicketCount = count($apiCodes);
            $apiPass = $studentTickets->status === 200
                && $studentTickets->success()
                && $apiTicketCount === 1
                && $apiCodes[0] === $expectedTicketCode;

            $studentPage = $this->http->request('GET', '/mahasiswa/tickets', [
                'accept' => 'text/html',
                'cookie' => (string) $ticketState['cookie'],
            ]);
            $pageStatus = $studentPage->status;
            $pageTicketCount = substr_count($studentPage->body, '<article class="ticket-card">');
            $pagePass = $pageStatus === 200
                && $pageTicketCount === 1
                && str_contains($studentPage->body, $expectedTicketCode)
                && str_contains($studentPage->body, $eventName);

            $studentAccountResults[] = [
                'nim' => (string) $ticketRow['nim'],
                'ticket_code' => $expectedTicketCode,
                'api_status' => $apiStatus,
                'api_ticket_count' => $apiTicketCount,
                'api_pass' => $apiPass,
                'page_status' => $pageStatus,
                'page_ticket_count' => $pageTicketCount,
                'page_pass' => $pagePass,
            ];
        }

        $studentApiPassed = count($studentAccountResults) > 0
            && count(array_filter(
                $studentAccountResults,
                static fn (array $account): bool => $account['api_pass'] === true
            )) === count($studentAccountResults);
        $studentPagesPassed = count($studentAccountResults) > 0
            && count(array_filter(
                $studentAccountResults,
                static fn (array $account): bool => $account['page_pass'] === true
            )) === count($studentAccountResults);
        $verifiedStudents = count($studentAccountResults);
        $verifiedApiStudents = count(array_filter(
            $studentAccountResults,
            static fn (array $account): bool => $account['api_pass'] === true
        ));
        $verifiedPageStudents = count(array_filter(
            $studentAccountResults,
            static fn (array $account): bool => $account['page_pass'] === true
        ));
        $result['student_api'] = [
            'pass' => $studentApiPassed,
            'accounts_verified' => $verifiedStudents,
            'accounts_with_one_matching_ticket' => $verifiedApiStudents,
            'accounts' => $studentAccountResults,
            'summary' => $verifiedApiStudents . '/' . $verifiedStudents
                . ' akun masing-masing memiliki tepat 1 tiket di API',
        ];
        $result['student_page'] = [
            'pass' => $studentPagesPassed,
            'accounts_verified' => $verifiedStudents,
            'accounts_with_ticket_visible' => $verifiedPageStudents,
            'accounts' => $studentAccountResults,
            'summary' => $verifiedPageStudents . '/' . $verifiedStudents
                . ' akun masing-masing melihat tiketnya di halaman',
        ];

        $qr = $this->http->request('GET', '/mahasiswa/tickets/' . $ticketId . '/qr', [
            'accept' => 'image/svg+xml',
            'cookie' => (string) $winnerState['cookie'],
        ]);
        $contentType = $qr->header('content-type') ?? '';
        $qrOk = $qr->status === 200
            && str_contains(strtolower($contentType), 'image/svg+xml')
            && str_contains($qr->body, '<svg');
        $result['qr'] = [
            'pass' => $qrOk,
            'status' => $qr->status,
            'content_type' => $contentType,
            'summary' => $qrOk ? 'HTTP 200 image/svg+xml' : 'QR tidak dapat dirender',
        ];

        if (!is_array($panitiaState)) {
            $result['panitia_api']['summary'] = 'login panitia tidak tersedia';
            $result['panitia_page']['summary'] = 'login panitia tidak tersedia';

            return $result;
        }

        $participants = $this->http->request(
            'GET',
            '/api/panitia/events/' . $eventId . '/participants',
            [
                'accept' => 'application/json',
                'cookie' => (string) $panitiaState['cookie'],
                'csrf' => (string) $panitiaState['csrf'],
            ]
        );
        $participantRows = [];
        $participantsData = $participants->data();

        foreach ((array) ($participantsData['participants'] ?? []) as $participant) {
            if (is_array($participant)) {
                $participantRows[] = $participant;
            }
        }

        $apiNims = array_map(
            static fn (array $participant): string => (string) ($participant['participant_nim'] ?? ''),
            $participantRows
        );
        $dbNims = array_map(static fn (array $ticket): string => (string) $ticket['nim'], $tickets);
        sort($apiNims);
        sort($dbNims);
        $participantsApiOk = $participants->status === 200
            && $participants->success()
            && count($participantRows) === count($tickets)
            && $apiNims === $dbNims;
        $result['panitia_api'] = [
            'pass' => $participantsApiOk,
            'status' => $participants->status,
            'count' => count($participantRows),
            'summary' => $participantsApiOk
                ? count($participantRows) . ' peserta sesuai database'
                : 'daftar peserta tidak sesuai',
        ];

        $panitiaPage = $this->http->request('GET', '/panitia/participants/' . $eventId, [
            'accept' => 'text/html',
            'cookie' => (string) $panitiaState['cookie'],
        ]);
        $visibleParticipantNims = array_map(
            static fn (array $ticket): string => (string) $ticket['nim'],
            $tickets
        );
        $allParticipantNimsVisible = $visibleParticipantNims !== [];

        foreach ($visibleParticipantNims as $nim) {
            if ($nim === '' || !str_contains($panitiaPage->body, $nim)) {
                $allParticipantNimsVisible = false;
                break;
            }
        }

        $visibleParticipantCount = substr_count($panitiaPage->body, 'data-participant-row');
        $participantsPageOk = $panitiaPage->status === 200
            && str_contains($panitiaPage->body, $eventName)
            && $visibleParticipantCount === count($tickets)
            && $allParticipantNimsVisible;
        $result['panitia_page'] = [
            'pass' => $participantsPageOk,
            'participants_visible' => $visibleParticipantCount,
            'participants_expected' => count($tickets),
            'status' => $panitiaPage->status,
            'summary' => $participantsPageOk
                ? $visibleParticipantCount . '/' . count($tickets) . ' peserta tampil di halaman'
                : $visibleParticipantCount . '/' . count($tickets) . ' peserta; halaman atau identitas tidak sesuai',
        ];

        return $result;
    }

    /**
     * @param array<int, float> $values
     * @return array{min:float,avg:float,p50:float,p95:float,max:float}
     */
    private function latencies(array $values): array
    {
        if ($values === []) {
            return ['min' => 0.0, 'avg' => 0.0, 'p50' => 0.0, 'p95' => 0.0, 'max' => 0.0];
        }

        $sorted = $values;
        sort($sorted);
        $count = count($values);
        $sum = array_sum($values);

        $percentile = static function (array $sorted, float $p): float {
            $index = (int) ceil(($p / 100) * count($sorted)) - 1;
            $index = max(0, min(count($sorted) - 1, $index));

            return (float) $sorted[$index];
        };

        return [
            'min' => round((float) $sorted[0], 2),
            'avg' => round($sum / $count, 2),
            'p50' => round($percentile($sorted, 50), 2),
            'p95' => round($percentile($sorted, 95), 2),
            'max' => round((float) $sorted[$count - 1], 2),
        ];
    }
}
