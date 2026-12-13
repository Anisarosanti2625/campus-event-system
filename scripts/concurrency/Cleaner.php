<?php

declare(strict_types=1);

namespace CampusEvent\Concurrency;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Session-scoped cleanup.
 *
 * Every row is matched by both its manifest ID and the session marker before
 * deletion. If anything unexpected is found (for example a real participant
 * on the test event), cleanup aborts without deleting anything.
 */
final class Cleaner
{
    private const MAX_CLEANUP_REQUESTS = 10000;

    public function __construct(
        private readonly Database $database,
        private readonly ?\Closure $logger = null
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function cleanup(TestSession $session, bool $dryRun = false): array
    {
        $manifest = $session->manifest();
        $status = (string) ($manifest['status'] ?? '');

        if ($status === 'cleaned' && $dryRun === false) {
            return [
                'already_cleaned' => true,
                'session_id' => $session->id(),
                'message' => 'Sesi sudah dibersihkan sebelumnya.',
            ];
        }

        if ($dryRun) {
            $plan = $this->buildPlan($session, $manifest);

            return [
                'dry_run' => true,
                'session_id' => $session->id(),
                'plan' => $plan,
            ];
        }

        $baseline = is_array($manifest['baseline_counts'] ?? null) ? $manifest['baseline_counts'] : [];
        $deleteSummary = [];

        try {
            $deleteSummary = $this->database->transaction(function (PDO $pdo) use ($session, $manifest): array {
                $plan = $this->buildPlan($session, $manifest);
                $ticketIds = $plan['ticket_ids'];
                $eventIds = $plan['event_ids'];
                $userIds = $plan['user_ids'];

                if ($ticketIds !== []) {
                    $scopeConditions = [];
                    $scopeParams = [];
                    if ($eventIds !== []) {
                        $scopeConditions[] = 'event_id IN (' . $this->placeholders($eventIds) . ')';
                        $scopeParams = array_merge($scopeParams, $eventIds);
                    }
                    if ($userIds !== []) {
                        $scopeConditions[] = 'user_id IN (' . $this->placeholders($userIds) . ')';
                        $scopeParams = array_merge($scopeParams, $userIds);
                    }

                    $stmt = $pdo->prepare(
                        'DELETE FROM tickets
                         WHERE id IN (' . $this->placeholders($ticketIds) . ')
                           AND (' . implode(' OR ', $scopeConditions) . ')'
                    );
                    $stmt->execute(array_merge($ticketIds, $scopeParams));

                    if ($stmt->rowCount() !== count($ticketIds)) {
                        throw new RuntimeException('Jumlah tiket yang dihapus tidak sesuai rencana.');
                    }
                }

                foreach ($plan['event_rows'] as $event) {
                    $stmt = $pdo->prepare(
                        'DELETE FROM events
                         WHERE id = :id AND created_by = :created_by AND name = :name
                           AND description = :description AND location = :location AND quota = :quota'
                    );
                    $stmt->execute([
                        'id' => (int) $event['id'],
                        'created_by' => (int) $event['created_by'],
                        'name' => (string) $event['name'],
                        'description' => (string) $event['description'],
                        'location' => (string) $event['location'],
                        'quota' => (int) $event['quota'],
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException('Identitas event berubah saat cleanup; transaksi dibatalkan.');
                    }
                }

                foreach ($plan['user_rows'] as $user) {
                    $nimCondition = $user['nim'] === null ? 'nim IS NULL' : 'nim = :nim';
                    $stmt = $pdo->prepare(
                        'DELETE FROM users
                         WHERE id = :id AND ' . $nimCondition . '
                           AND name = :name AND email = :email AND role = :role'
                    );
                    $params = [
                        'id' => (int) $user['id'],
                        'name' => (string) $user['name'],
                        'email' => (string) $user['email'],
                        'role' => (string) $user['role'],
                    ];
                    if ($user['nim'] !== null) {
                        $params['nim'] = (string) $user['nim'];
                    }
                    $stmt->execute($params);

                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException('Identitas user berubah saat cleanup; transaksi dibatalkan.');
                    }
                }

                return [
                    'tickets_deleted' => count($ticketIds),
                    'events_deleted' => count($eventIds),
                    'users_deleted' => count($userIds),
                    'ticket_ids' => $ticketIds,
                    'event_ids' => $eventIds,
                    'user_ids' => $userIds,
                    'user_emails' => array_values(array_map(
                        static fn (array $row): string => (string) $row['email'],
                        $plan['user_rows']
                    )),
                ];
            });
        } catch (Throwable $exception) {
            $session->put([
                'status' => 'cleanup_failed',
                'cleanup_error' => $exception->getMessage(),
                'cleanup_failed_at' => gmdate('c'),
            ]);

            throw $exception;
        }

        $markerCounts = $this->markerCounts($session);

        if (array_sum($markerCounts) !== 0) {
            $exception = new RuntimeException('Cleanup menyisakan data bermarker sesi; status tidak ditandai cleaned.');
            $session->put([
                'status' => 'cleanup_failed',
                'cleanup_error' => $exception->getMessage(),
                'cleanup_failed_at' => gmdate('c'),
            ]);

            throw $exception;
        }

        $afterCounts = $this->database->counts();
        $comparison = Database::compareCounts($baseline, $afterCounts);

        $cleanup = [
            'cleaned_at' => gmdate('c'),
            'dry_run' => false,
            'deleted' => $deleteSummary,
            'marker_counts_after' => $markerCounts,
            'database_counts_after' => $afterCounts,
            'baseline_counts' => $baseline,
            'baseline_restored' => $comparison['restored'],
            'baseline_differences' => $comparison['differences'],
        ];

        $session->put([
            'status' => 'cleaned',
            'cleaned_at' => $cleanup['cleaned_at'],
            'cleanup' => $cleanup,
        ]);

        $this->log(sprintf(
            'Cleanup selesai: %d tiket, %d event, %d user dihapus. Baseline %s.',
            (int) $deleteSummary['tickets_deleted'],
            (int) $deleteSummary['events_deleted'],
            (int) $deleteSummary['users_deleted'],
            $comparison['restored'] ? 'kembali identik' : 'berubah (lihat manifest)'
        ));

        return $cleanup;
    }

    /**
     * @param array<string, mixed> $manifest
     * @return array{event_ids:array<int,int>,user_ids:array<int,int>,ticket_ids:array<int,int>,details:array<string,mixed>}
     */
    private function buildPlan(TestSession $session, array $manifest): array
    {
        if (($manifest['database_name'] ?? null) !== $this->database->name()) {
            throw new RuntimeException('Database manifest tidak cocok dengan database aktif; cleanup dibatalkan.');
        }

        $config = $manifest['config'] ?? null;
        if (!is_array($config)) {
            throw new RuntimeException('Konfigurasi sesi tidak tersedia di manifest; cleanup dibatalkan.');
        }

        $requests = filter_var($config['requests'] ?? null, FILTER_VALIDATE_INT);
        $quota = filter_var($config['quota'] ?? null, FILTER_VALIDATE_INT);
        if (!is_int($requests) || $requests < 1 || $requests > self::MAX_CLEANUP_REQUESTS
            || !is_int($quota) || $quota < 1
        ) {
            throw new RuntimeException('Konfigurasi sesi tidak valid; cleanup dibatalkan.');
        }

        $panitiaManifest = $manifest['panitia'] ?? [];
        $studentsManifest = $manifest['students'] ?? [];
        $eventManifest = $manifest['event'] ?? [];
        if ((!is_array($panitiaManifest) && $panitiaManifest !== [])
            || (!is_array($studentsManifest) && $studentsManifest !== [])
            || (!is_array($eventManifest) && $eventManifest !== [])
        ) {
            throw new RuntimeException('Identitas manifest tidak valid; cleanup dibatalkan.');
        }

        $expectedPanitia = [
            'nim' => null,
            'name' => $session->panitiaName(),
            'email' => $session->panitiaEmail(),
            'role' => 'panitia',
        ];
        $panitiaManifestId = 0;
        if ($panitiaManifest !== []) {
            $this->assertManifestIdentity($panitiaManifest, $expectedPanitia, 'panitia');
            $parsedPanitiaId = filter_var($panitiaManifest['id'] ?? null, FILTER_VALIDATE_INT);
            if (!is_int($parsedPanitiaId) || $parsedPanitiaId < 1) {
                throw new RuntimeException('ID panitia manifest tidak valid; cleanup dibatalkan.');
            }
            $panitiaManifestId = $parsedPanitiaId;
        }

        $expectedStudents = [];
        $expectedByEmail = [$expectedPanitia['email'] => $expectedPanitia];
        $expectedByNim = [];
        for ($sequence = 1; $sequence <= $requests; $sequence++) {
            $expected = [
                'nim' => $session->studentNim($sequence),
                'name' => $session->studentName($sequence),
                'email' => $session->studentEmail($sequence),
                'role' => 'mahasiswa',
            ];
            $expectedStudents[$sequence] = $expected;
            $expectedByEmail[$expected['email']] = $expected;
            $expectedByNim[$expected['nim']] = $expected;
        }

        $manifestStudentIds = [];
        $seenManifestIds = [];
        foreach ($studentsManifest as $student) {
            if (!is_array($student)) {
                throw new RuntimeException('Identitas mahasiswa manifest tidak valid; cleanup dibatalkan.');
            }

            $sequence = filter_var($student['sequence'] ?? null, FILTER_VALIDATE_INT);
            $studentId = filter_var($student['id'] ?? null, FILTER_VALIDATE_INT);
            if (!is_int($sequence) || !isset($expectedStudents[$sequence])
                || !is_int($studentId) || $studentId < 1
                || isset($manifestStudentIds[$sequence])
                || isset($seenManifestIds[$studentId])
            ) {
                throw new RuntimeException('ID/urutan mahasiswa manifest tidak valid; cleanup dibatalkan.');
            }

            $this->assertManifestIdentity($student, $expectedStudents[$sequence], 'mahasiswa');
            $manifestStudentIds[$sequence] = $studentId;
            $seenManifestIds[$studentId] = true;
        }

        $userRows = [];
        $panitiaRow = $this->findExpectedUser($expectedPanitia, $panitiaManifestId);
        if ($panitiaRow !== null) {
            $userRows[(int) $panitiaRow['id']] = $panitiaRow;
        }

        foreach ($expectedStudents as $sequence => $expected) {
            $row = $this->findExpectedUser($expected, (int) ($manifestStudentIds[$sequence] ?? 0));
            if ($row !== null) {
                $userRows[(int) $row['id']] = $row;
            }
        }

        foreach ($this->database->fetchAll(
            'SELECT id, nim, name, email, role FROM users WHERE email LIKE :email_prefix',
            ['email_prefix' => $session->emailPrefix() . '%']
        ) as $row) {
            $expected = $expectedByEmail[(string) $row['email']] ?? null;
            if (!is_array($expected)) {
                throw new RuntimeException('Ditemukan email asing dengan marker sesi; cleanup dibatalkan.');
            }

            $this->assertExpectedUser($row, $expected, 'email bermarker sesi');
            $userRows[(int) $row['id']] = $row;
        }

        foreach ($this->database->fetchAll(
            'SELECT id, nim, name, email, role FROM users WHERE nim LIKE :nim_prefix',
            ['nim_prefix' => $session->studentNimPrefix() . '%']
        ) as $row) {
            $expected = $expectedByNim[(string) ($row['nim'] ?? '')] ?? null;
            if (!is_array($expected)) {
                throw new RuntimeException('Ditemukan NIM asing dengan awalan sesi; cleanup dibatalkan.');
            }

            $this->assertExpectedUser($row, $expected, 'NIM bermarker sesi');
            $userRows[(int) $row['id']] = $row;
        }

        $userIds = array_map('intval', array_keys($userRows));
        $panitiaId = is_array($panitiaRow) ? (int) $panitiaRow['id'] : 0;
        $eventName = $session->eventName();
        $eventId = 0;
        if ($eventManifest !== []) {
            $parsedEventId = filter_var($eventManifest['id'] ?? null, FILTER_VALIDATE_INT);
            if (!is_int($parsedEventId) || $parsedEventId < 1) {
                throw new RuntimeException('ID event manifest tidak valid; cleanup dibatalkan.');
            }
            $eventId = $parsedEventId;
            $manifestEventQuota = filter_var($eventManifest['quota'] ?? null, FILTER_VALIDATE_INT);
            $manifestCreatorId = filter_var($eventManifest['created_by'] ?? null, FILTER_VALIDATE_INT);
            if ((string) ($eventManifest['name'] ?? '') !== $eventName
                || (string) ($eventManifest['description'] ?? '') !== $session->eventDescription()
                || (string) ($eventManifest['location'] ?? '') !== $session->eventLocation()
                || $manifestEventQuota !== $quota
                || !is_int($manifestCreatorId)
                || $manifestCreatorId < 1
                || ($panitiaId > 0 && $manifestCreatorId !== $panitiaId)
            ) {
                throw new RuntimeException('Data event manifest tidak cocok dengan marker sesi; cleanup dibatalkan.');
            }
        }

        $eventRows = [];
        if ($eventId > 0) {
            $row = $this->database->fetchOne(
                'SELECT id, created_by, name, description, location, quota FROM events WHERE id = :id',
                ['id' => $eventId]
            );
            if ($row !== null) {
                $this->assertEventRow($row, $panitiaId, $quota, $session);
                $eventRows[(int) $row['id']] = $row;
            }
        }

        $markedEvents = $this->database->fetchAll(
            'SELECT id, created_by, name, description, location, quota
             FROM events WHERE name LIKE :marker',
            ['marker' => '%' . $session->marker() . '%']
        );
        foreach ($markedEvents as $row) {
            $this->assertEventRow($row, $panitiaId, $quota, $session);
            if ($eventId > 0 && (int) $row['id'] !== $eventId) {
                throw new RuntimeException('ID event manifest tidak cocok dengan marker sesi; cleanup dibatalkan.');
            }
            $eventRows[(int) $row['id']] = $row;
        }

        if (count($eventRows) > 1) {
            throw new RuntimeException('Lebih dari satu event memiliki marker sesi; cleanup dibatalkan.');
        }

        $eventIds = array_map('intval', array_keys($eventRows));
        $ticketRows = [];

        if ($eventIds !== [] || $userIds !== []) {
            $conditions = [];
            $params = [];

            if ($eventIds !== []) {
                $conditions[] = 'event_id IN (' . $this->placeholders($eventIds) . ')';
                $params = array_merge($params, $eventIds);
            }

            if ($userIds !== []) {
                $conditions[] = 'user_id IN (' . $this->placeholders($userIds) . ')';
                $params = array_merge($params, $userIds);
            }

            $ticketRows = $this->database->fetchAll(
                'SELECT id, user_id, event_id, ticket_code FROM tickets WHERE ' . implode(' OR ', $conditions),
                $params
            );
        }

        foreach ($ticketRows as $ticket) {
            $ticketEventId = (int) $ticket['event_id'];
            $ticketUserId = (int) $ticket['user_id'];

            if (in_array($ticketEventId, $eventIds, true) && !in_array($ticketUserId, $userIds, true)) {
                throw new RuntimeException(
                    'Event uji memiliki tiket milik user non-uji; cleanup dibatalkan agar data asli tidak terhapus.'
                );
            }

            if (in_array($ticketUserId, $userIds, true) && !in_array($ticketEventId, $eventIds, true)) {
                throw new RuntimeException(
                    'Mahasiswa uji memiliki tiket di event lain; cleanup dibatalkan agar data tidak salah hapus.'
                );
            }
        }

        $ticketIds = array_map(static fn (array $row): int => (int) $row['id'], $ticketRows);

        return [
            'event_ids' => $eventIds,
            'user_ids' => $userIds,
            'ticket_ids' => $ticketIds,
            'event_rows' => array_values($eventRows),
            'user_rows' => array_values($userRows),
            'details' => [
                'event_names' => array_values(array_map(static fn (array $row): string => (string) $row['name'], $eventRows)),
                'user_emails' => array_values(array_map(static fn (array $row): string => (string) $row['email'], $userRows)),
                'ticket_codes' => array_values(array_map(static fn (array $row): string => (string) $row['ticket_code'], $ticketRows)),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function assertEventRow(array $row, int $panitiaId, int $quota, TestSession $session): void
    {
        if ($panitiaId < 1
            || (int) $row['created_by'] !== $panitiaId
            || (string) $row['name'] !== $session->eventName()
            || (string) $row['description'] !== $session->eventDescription()
            || (string) $row['location'] !== $session->eventLocation()
            || (int) $row['quota'] !== $quota
        ) {
            throw new RuntimeException('Identitas event tidak cocok dengan sesi; cleanup dibatalkan.');
        }
    }

    /**
     * @param array<string, mixed> $manifestRow
     * @param array{nim:?string,name:string,email:string,role:string} $expected
     */
    private function assertManifestIdentity(array $manifestRow, array $expected, string $label): void
    {
        foreach (['nim', 'name', 'email'] as $field) {
            if (($manifestRow[$field] ?? null) !== $expected[$field]) {
                throw new RuntimeException('Identitas ' . $label . ' manifest tidak cocok; cleanup dibatalkan.');
            }
        }

        if (array_key_exists('role', $manifestRow) && $manifestRow['role'] !== $expected['role']) {
            throw new RuntimeException('Role ' . $label . ' manifest tidak cocok; cleanup dibatalkan.');
        }
    }

    /**
     * @param array{nim:?string,name:string,email:string,role:string} $expected
     * @return array<string, mixed>|null
     */
    private function findExpectedUser(array $expected, int $manifestId): ?array
    {
        $matches = $this->database->fetchAll(
            'SELECT id, nim, name, email, role FROM users
             WHERE email = :email OR nim = :nim',
            ['email' => $expected['email'], 'nim' => $expected['nim']]
        );

        if (count($matches) > 1) {
            throw new RuntimeException('Identitas sesi menunjuk ke beberapa akun; cleanup dibatalkan.');
        }

        $identityRow = $matches[0] ?? null;
        if (is_array($identityRow)) {
            $this->assertExpectedUser($identityRow, $expected, 'akun sesi');
        }

        if ($manifestId > 0) {
            $idRow = $this->database->fetchOne(
                'SELECT id, nim, name, email, role FROM users WHERE id = :id',
                ['id' => $manifestId]
            );

            if (is_array($idRow)) {
                $this->assertExpectedUser($idRow, $expected, 'ID akun manifest');
                if (is_array($identityRow) && (int) $idRow['id'] !== (int) $identityRow['id']) {
                    throw new RuntimeException('ID akun manifest tidak cocok dengan identitas sesi; cleanup dibatalkan.');
                }
                $identityRow = $idRow;
            } elseif (is_array($identityRow)) {
                throw new RuntimeException('Akun sesi tidak cocok dengan ID manifest; cleanup dibatalkan.');
            }
        }

        return is_array($identityRow) ? $identityRow : null;
    }

    /**
     * @param array<string, mixed> $row
     * @param array{nim:?string,name:string,email:string,role:string} $expected
     */
    private function assertExpectedUser(array $row, array $expected, string $label): void
    {
        $rowNim = $row['nim'] === null ? null : (string) $row['nim'];
        if ($rowNim !== $expected['nim']
            || (string) $row['name'] !== $expected['name']
            || (string) $row['email'] !== $expected['email']
            || (string) $row['role'] !== $expected['role']
        ) {
            throw new RuntimeException('Identitas ' . $label . ' tidak cocok dengan marker sesi; cleanup dibatalkan.');
        }
    }

    /**
     * @return array<string, int>
     */
    private function markerCounts(TestSession $session): array
    {
        $nimPrefix = $session->studentNimPrefix() . '%';

        return [
            'events_by_name' => (int) $this->database->scalar(
                'SELECT COUNT(*) FROM events WHERE name = :name',
                ['name' => $session->eventName()]
            ),
            'users_by_email' => (int) $this->database->scalar(
                'SELECT COUNT(*) FROM users WHERE email LIKE :prefix',
                ['prefix' => $session->emailPrefix() . '%']
            ),
            'users_by_nim' => (int) $this->database->scalar(
                'SELECT COUNT(*) FROM users WHERE nim LIKE :prefix',
                ['prefix' => $nimPrefix]
            ),
        ];
    }

    /**
     * @param array<int, int> $values
     */
    private function placeholders(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }

    private function log(string $message): void
    {
        if ($this->logger instanceof \Closure) {
            ($this->logger)($message);
        }
    }
}
