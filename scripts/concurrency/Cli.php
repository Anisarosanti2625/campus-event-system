<?php

declare(strict_types=1);

namespace CampusEvent\Concurrency;

use App\Core\Env;
use RuntimeException;
use Throwable;

final class Cli
{
    private const MAIN_DATABASE = 'campus_event_system';

    public function __construct(private readonly string $root)
    {
    }

    /**
     * @param array<int, string> $arguments
     */
    public function run(array $arguments): int
    {
        $options = $this->parseArguments($arguments);

        if ($options['help']) {
            $this->write($this->usage());
            return 0;
        }

        if ($options['list']) {
            $this->listSessions();
            return 0;
        }

        if ($options['cleanup'] !== null) {
            return $this->cleanupSession($options);
        }

        if ($options['dry_run']) {
            throw new RuntimeException('--dry-run hanya dapat dipakai bersama --cleanup.');
        }

        if (!extension_loaded('curl') || !function_exists('curl_multi_init')) {
            throw new RuntimeException('Ekstensi PHP cURL dengan dukungan curl_multi wajib diaktifkan.');
        }

        Env::load($this->root . DIRECTORY_SEPARATOR . '.env');
        $appConfig = require $this->root . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'app.php';
        $databaseConfig = require $this->root . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'database.php';
        $authConfig = require $this->root . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'auth.php';
        $this->assertMainDatabase($databaseConfig);

        $baseUrl = $options['base_url'] ?? (string) ($appConfig['base_url'] ?? '');
        $sessionConfig = is_array($authConfig['session'] ?? null) ? $authConfig['session'] : [];
        $cookieName = (string) ($sessionConfig['name'] ?? 'campus_event_session');

        $this->confirm(
            'Pengujian akan membuat data sementara di ' . self::MAIN_DATABASE
                . ' dan mengirim request ke ' . $baseUrl . '. Data otomatis dibersihkan kecuali memakai --keep.',
            'TULIS TEST DATA KE ' . self::MAIN_DATABASE
        );

        $database = new Database($databaseConfig);
        $database->requireTables(['users', 'events', 'tickets']);
        $http = new HttpRunner($baseUrl, $cookieName);
        $this->preflight($http, $cookieName);

        $baselineCounts = $database->counts();
        $session = TestSession::create($this->root, [
            'database_name' => $database->name(),
            'app_url' => $http->baseUrl(),
            'config' => [
                'requests' => $options['requests'],
                'quota' => $options['quota'],
            ],
            'baseline_counts' => $baselineCounts,
        ]);

        return $this->runTest($options, $database, $http, $session);
    }

    /**
     * @param array<int, string> $arguments
     * @return array{help:bool,list:bool,cleanup:?string,dry_run:bool,keep:bool,requests:int,quota:int,base_url:?string}
     */
    private function parseArguments(array $arguments): array
    {
        $options = [
            'help' => false,
            'list' => false,
            'cleanup' => null,
            'dry_run' => false,
            'keep' => false,
            'requests' => 100,
            'quota' => 5,
            'base_url' => null,
        ];

        for ($index = 0; $index < count($arguments); $index++) {
            $argument = $arguments[$index];

            if ($argument === '--help' || $argument === '-h') {
                $options['help'] = true;
            } elseif ($argument === '--list') {
                $options['list'] = true;
            } elseif ($argument === '--keep') {
                $options['keep'] = true;
            } elseif ($argument === '--dry-run') {
                $options['dry_run'] = true;
            } elseif ($argument === '--cleanup') {
                $options['cleanup'] = $this->optionValue($arguments, $index, '--cleanup');
            } elseif (str_starts_with($argument, '--cleanup=')) {
                $options['cleanup'] = substr($argument, strlen('--cleanup='));
            } elseif ($argument === '--requests') {
                $options['requests'] = $this->positiveInteger(
                    $this->optionValue($arguments, $index, '--requests'),
                    '--requests'
                );
            } elseif (str_starts_with($argument, '--requests=')) {
                $options['requests'] = $this->positiveInteger(substr($argument, strlen('--requests=')), '--requests');
            } elseif ($argument === '--quota') {
                $options['quota'] = $this->positiveInteger(
                    $this->optionValue($arguments, $index, '--quota'),
                    '--quota'
                );
            } elseif (str_starts_with($argument, '--quota=')) {
                $options['quota'] = $this->positiveInteger(substr($argument, strlen('--quota=')), '--quota');
            } elseif ($argument === '--base-url') {
                $options['base_url'] = $this->optionValue($arguments, $index, '--base-url');
            } elseif (str_starts_with($argument, '--base-url=')) {
                $options['base_url'] = substr($argument, strlen('--base-url='));
            } else {
                throw new RuntimeException('Argumen tidak dikenal: ' . $argument . '. Gunakan --help untuk bantuan.');
            }
        }

        if ($options['requests'] < 1 || $options['quota'] < 1) {
            throw new RuntimeException('Jumlah permintaan dan kuota harus lebih besar dari 0.');
        }

        if ($options['requests'] > TestSession::MAX_REQUESTS) {
            throw new RuntimeException(sprintf(
                'Jumlah permintaan dibatasi maksimal %d untuk menjaga beban server.',
                TestSession::MAX_REQUESTS
            ));
        }

        if ($options['cleanup'] !== null) {
            TestSession::assertValidId($options['cleanup']);

            if ($options['keep'] || $options['requests'] !== 100 || $options['quota'] !== 5 || $options['base_url'] !== null) {
                throw new RuntimeException('--cleanup tidak dapat digabung dengan opsi pengujian.');
            }
        } elseif ($options['dry_run']) {
            throw new RuntimeException('--dry-run hanya dapat dipakai bersama --cleanup.');
        }

        if ($options['list'] && ($options['cleanup'] !== null || $options['dry_run'] || $options['keep'])) {
            throw new RuntimeException('--list tidak dapat digabung dengan opsi lain.');
        }

        return $options;
    }

    /**
     * @param array<int, string> $arguments
     */
    private function optionValue(array $arguments, int &$index, string $option): string
    {
        $index++;
        $value = $arguments[$index] ?? '';

        if ($value === '' || str_starts_with($value, '--')) {
            throw new RuntimeException('Nilai untuk ' . $option . ' wajib diisi.');
        }

        return $value;
    }

    private function positiveInteger(string $value, string $option): int
    {
        $parsed = filter_var($value, FILTER_VALIDATE_INT);

        if (!is_int($parsed) || $parsed < 1) {
            throw new RuntimeException('Nilai ' . $option . ' harus bilangan bulat positif.');
        }

        return $parsed;
    }

    private function preflight(HttpRunner $http, string $cookieName): void
    {
        $response = $http->request('GET', '/api/auth/csrf', ['accept' => 'application/json']);
        $token = $response->data()['csrf_token'] ?? null;

        if ($response->status !== 200
            || !$response->success()
            || !is_string($token)
            || $token === ''
            || $response->cookie($cookieName) === null
        ) {
            throw new RuntimeException(sprintf(
                'Preflight ke %s gagal (HTTP %d%s). Pastikan URL menunjuk ke aplikasi utama yang aktif.',
                $http->baseUrl(),
                $response->status,
                $response->code() !== '' ? ', ' . $response->code() : ''
            ));
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    private function runTest(
        array $options,
        Database $database,
        HttpRunner $http,
        TestSession $session
    ): int {
        $logger = fn (string $message) => $this->write('[info] ' . $message . PHP_EOL);
        $cleaner = new Cleaner($database, $logger);
        $studentStates = [];
        $panitiaState = null;
        $result = null;
        $runError = null;
        $cleanupResult = null;
        $cleanupError = null;

        $this->write('[info] ID sesi: ' . $session->id() . PHP_EOL);

        try {
            $session->put(['status' => 'running']);
            $manifest = (new Seeder($database, $session, $logger))->seed($options);
            $password = $session->testPassword();
            $studentStatesById = [];
            $studentCount = count($manifest['students']);

            foreach ($manifest['students'] as $index => $student) {
                $state = $http->login([
                    'role' => 'mahasiswa',
                    'identifier' => (string) $student['nim'],
                    'password' => $password,
                    'user_id' => (int) $student['id'],
                ]);
                $studentStates[] = $state;
                $studentStatesById[(int) $state['user_id']] = $state;

                if (($index + 1) % 10 === 0 || $index + 1 === $studentCount) {
                    $this->write(sprintf("[info] Sesi mahasiswa siap: %d/%d\n", $index + 1, $studentCount));
                }
            }

            $panitia = $manifest['panitia'];
            $panitiaState = $http->login([
                'role' => 'panitia',
                'identifier' => (string) $panitia['email'],
                'password' => $password,
                'user_id' => (int) $panitia['id'],
            ]);

            $this->write(sprintf(
                "[info] Mengirim %d klaim bersamaan dengan kuota %d...\n",
                (int) $options['requests'],
                (int) $options['quota']
            ));
            $claims = $http->claimConcurrent(
                $studentStates,
                (int) $manifest['event']['id']
            );
            $probes = $this->runProbes($http, $claims, $studentStatesById, (int) $manifest['event']['id']);
            $result = (new Verifier($database, $session, $http))->verify(
                $claims,
                $probes,
                $studentStates,
                $panitiaState
            );
            $result['login_summary'] = [
                'students_ready' => count($studentStates),
                'panitia_ready' => $panitiaState !== null,
            ];
            $result['requests'] = $claims['requests'];
            $session->put([
                'test_status' => $result['overall_pass'] ? 'passed' : 'failed',
                'result_summary' => $result['http_summary'],
                'status' => $result['overall_pass'] ? 'verified' : 'verification_failed',
            ]);
        } catch (Throwable $exception) {
            $runError = $exception;
            $session->put([
                'test_status' => 'failed',
                'error' => $exception->getMessage(),
                'status' => 'failed',
            ]);
        } finally {
            foreach ($studentStates as $state) {
                try {
                    if (!$http->logout($state)) {
                        $this->write('[warn] Satu sesi mahasiswa tidak berhasil logout.' . PHP_EOL);
                    }
                } catch (Throwable $exception) {
                    $this->write('[warn] Logout mahasiswa gagal: ' . $exception->getMessage() . PHP_EOL);
                }
            }

            if (is_array($panitiaState)) {
                try {
                    if (!$http->logout($panitiaState)) {
                        $this->write('[warn] Sesi panitia tidak berhasil logout.' . PHP_EOL);
                    }
                } catch (Throwable $exception) {
                    $this->write('[warn] Logout panitia gagal: ' . $exception->getMessage() . PHP_EOL);
                }
            }

            if (!$options['keep']) {
                try {
                    $cleanupResult = $cleaner->cleanup($session);
                } catch (Throwable $exception) {
                    $cleanupError = $exception;
                    $this->write('[error] Cleanup gagal: ' . $exception->getMessage() . PHP_EOL);
                }
            }
        }

        if ($options['keep']) {
            $this->write('[warn] Data uji dipertahankan. Bersihkan dengan --cleanup=' . $session->id() . PHP_EOL);
            $this->printRetainedCredentials($session, $result);
        }

        if (is_array($result)) {
            $result['cleanup'] = $cleanupResult;

            if ($cleanupError instanceof Throwable) {
                $result['cleanup_error'] = $cleanupError->getMessage();
                $result['overall_pass'] = false;
            }

            $session->writeJsonEvidence('result.json', $result);
            $session->writeTextEvidence('requests.csv', $this->requestsCsv($result));
        } else {
            $session->writeJsonEvidence('result.json', [
                'task' => 'Concurrency CLI',
                'generated_at' => gmdate('c'),
                'session_id' => $session->id(),
                'overall_pass' => false,
                'error' => $runError?->getMessage() ?? 'Pengujian gagal tanpa detail error.',
                'cleanup' => $cleanupResult,
                'cleanup_error' => $cleanupError?->getMessage(),
            ]);
        }

        if ($runError instanceof Throwable) {
            $this->write('[error] Pengujian gagal: ' . $runError->getMessage() . PHP_EOL);
        }

        if (!$options['keep'] && $cleanupError === null) {
            $this->write('[info] Data uji sesi ini sudah dibersihkan.' . PHP_EOL);
        }

        $this->write('[info] Evidence: ' . $session->evidencePath('result.json') . PHP_EOL);

        if ($cleanupError instanceof Throwable || $runError instanceof Throwable) {
            return 1;
        }

        $passed = is_array($result) && ($result['overall_pass'] ?? false) === true;
        $this->write($passed ? "[result] LULUS\n" : "[result] GAGAL — lihat evidence untuk detail.\n");

        return $passed ? 0 : 1;
    }

    /**
     * @param array<string, mixed>|null $result
     */
    private function printRetainedCredentials(TestSession $session, ?array $result): void
    {
        $manifest = $session->manifest();
        $panitia = is_array($manifest['panitia'] ?? null) ? $manifest['panitia'] : [];
        $students = is_array($manifest['students'] ?? null) ? $manifest['students'] : [];
        $winnerNims = [];

        foreach (($result['requests'] ?? []) as $request) {
            if (is_array($request) && ($request['success'] ?? false) === true) {
                $nim = (string) ($request['nim'] ?? '');
                if ($nim !== '') {
                    $winnerNims[] = $nim;
                }
            }
        }

        if ($winnerNims === [] && isset($students[0]['nim'])) {
            $winnerNims[] = (string) $students[0]['nim'];
        }

        $this->write("[demo] Kredensial sesi yang dipertahankan:\n");
        $this->write('  Panitia: ' . (string) ($panitia['email'] ?? '-') . PHP_EOL);
        $this->write('  Mahasiswa pemenang: ' . ($winnerNims !== [] ? implode(', ', $winnerNims) : '-') . PHP_EOL);
        $this->write('  Password uji (semua akun): ' . $session->testPassword() . PHP_EOL);
    }

    /**
     * @param array<string, mixed> $claims
     * @param array<int, array<string, mixed>> $statesByUserId
     * @return array<string, mixed>
     */
    private function runProbes(
        HttpRunner $http,
        array $claims,
        array $statesByUserId,
        int $eventId
    ): array {
        $winners = array_values(array_filter(
            $claims['requests'],
            static fn (array $row): bool => ($row['success'] ?? false) === true
        ));
        $winnerResults = [];

        foreach ($winners as $winner) {
            $state = $statesByUserId[(int) ($winner['user_id'] ?? 0)] ?? null;

            if (!is_array($state)) {
                continue;
            }

            $response = $http->request('POST', '/api/mahasiswa/tickets/claim', [
                'accept' => 'application/json',
                'cookie' => (string) $state['cookie'],
                'csrf' => (string) $state['csrf'],
                'json' => ['event_id' => $eventId],
            ]);
            $winnerResults[] = [
                'nim' => (string) $state['identifier'],
                'status' => $response->status,
                'code' => $response->code(),
            ];
        }

        $quotaLoser = null;

        foreach ($claims['requests'] as $row) {
            if (($row['status'] ?? 0) === 409 && ($row['code'] ?? '') === 'QUOTA_EXHAUSTED') {
                $quotaLoser = $row;
                break;
            }
        }

        $loserResult = [
            'attempted' => 0,
            'rejected_as_quota' => false,
        ];

        if (is_array($quotaLoser)) {
            $state = $statesByUserId[(int) ($quotaLoser['user_id'] ?? 0)] ?? null;

            if (is_array($state)) {
                $response = $http->request('POST', '/api/mahasiswa/tickets/claim', [
                    'accept' => 'application/json',
                    'cookie' => (string) $state['cookie'],
                    'csrf' => (string) $state['csrf'],
                    'json' => ['event_id' => $eventId],
                ]);
                $loserResult = [
                    'attempted' => 1,
                    'rejected_as_quota' => $response->status === 409 && $response->code() === 'QUOTA_EXHAUSTED',
                    'status' => $response->status,
                    'code' => $response->code(),
                ];
            }
        }

        return [
            'enabled' => true,
            'winner' => [
                'attempted' => count($winnerResults),
                'rejected_as_duplicate' => count(array_filter(
                    $winnerResults,
                    static fn (array $row): bool => $row['status'] === 409 && $row['code'] === 'TICKET_ALREADY_CLAIMED'
                )),
                'results' => $winnerResults,
            ],
            'loser' => $loserResult,
        ];
    }

    /**
     * @param array<string, mixed> $result
     */
    private function requestsCsv(array $result): string
    {
        $stream = fopen('php://temp', 'w+');

        if ($stream === false) {
            throw new RuntimeException('Buffer CSV tidak dapat dibuat.');
        }

        fputcsv($stream, ['index', 'status', 'code', 'elapsed_ms']);

        foreach (($result['requests'] ?? []) as $request) {
            if (!is_array($request)) {
                continue;
            }

            fputcsv($stream, [
                (int) ($request['index'] ?? 0),
                (int) ($request['status'] ?? 0),
                (string) ($request['code'] ?? ''),
                (float) ($request['latency_ms'] ?? 0),
            ]);
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return is_string($csv) ? $csv : '';
    }

    /**
     * @param array<string, mixed> $options
     */
    private function cleanupSession(array $options): int
    {
        $session = TestSession::load($this->root, (string) $options['cleanup']);
        $manifest = $session->manifest();

        if (($manifest['status'] ?? '') === 'cleaned') {
            $this->write('[info] Sesi ' . $session->id() . ' sudah dibersihkan.' . PHP_EOL);
            return 0;
        }

        Env::load($this->root . DIRECTORY_SEPARATOR . '.env');
        $databaseConfig = require $this->root . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'database.php';
        $this->assertMainDatabase($databaseConfig);

        if (!$options['dry_run']) {
            $this->confirm(
                'Cleanup akan menghapus hanya data yang tercatat untuk sesi ' . $session->id() . '.',
                'HAPUS TEST DATA ' . $session->id() . ' DARI ' . self::MAIN_DATABASE
            );
        }

        $database = new Database($databaseConfig);
        $result = (new Cleaner($database, fn (string $message) => $this->write('[info] ' . $message . PHP_EOL)))
            ->cleanup($session, (bool) $options['dry_run']);
        $this->write(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);

        return 0;
    }

    private function listSessions(): void
    {
        $sessions = TestSession::all($this->root);

        if ($sessions === []) {
            $this->write("Belum ada sesi concurrency.\n");
            return;
        }

        foreach ($sessions as $session) {
            $this->write(sprintf(
                "%s  %-20s  %s\n",
                (string) ($session['session_id'] ?? ''),
                (string) ($session['status'] ?? ''),
                (string) ($session['created_at'] ?? '')
            ));
        }
    }

    private function confirm(string $description, string $expected): void
    {
        $this->write("[konfirmasi] " . $description . PHP_EOL);
        $this->write('Ketik "' . $expected . '" untuk melanjutkan: ');
        $answer = fgets(STDIN);

        if (!is_string($answer) || trim($answer) !== $expected) {
            throw new RuntimeException('Konfirmasi tidak cocok; tidak ada perubahan database yang dilakukan.');
        }
    }

    /**
     * @param array<string, mixed> $databaseConfig
     */
    private function assertMainDatabase(array $databaseConfig): void
    {
        $databaseName = (string) ($databaseConfig['database'] ?? '');

        if ($databaseName !== self::MAIN_DATABASE) {
            throw new RuntimeException(sprintf(
                'Database harus "%s" agar data demo terlihat di website utama; konfigurasi saat ini "%s".',
                self::MAIN_DATABASE,
                $databaseName
            ));
        }
    }

    private function usage(): string
    {
        return <<<TEXT
CampusEvent concurrency test

Penggunaan:
  php scripts/concurrency_test.php [--requests=100] [--quota=5] [--keep] [--base-url=URL]
  php scripts/concurrency_test.php --list
  php scripts/concurrency_test.php --cleanup=ID [--dry-run]

Opsi:
  --requests N     Jumlah akun/klaim mahasiswa uji, 1-100 (default: 100)
  --quota N        Kuota event uji (default: 5)
  --keep           Pertahankan akun, event, dan tiket setelah pengujian
  --base-url URL   Override APP_URL (default dari Config/app.php dan .env)
  --list           Tampilkan sesi yang pernah dibuat
  --cleanup=ID     Hapus hanya data yang terkait dengan ID sesi
  --dry-run        Tampilkan rencana cleanup tanpa menghapus data
  --help, -h       Tampilkan bantuan

Operasi tulis meminta konfirmasi database secara interaktif.
Default pengujian otomatis membersihkan data sesi setelah selesai.

TEXT;
    }

    private function write(string $message): void
    {
        fwrite(STDOUT, $message);
    }
}
