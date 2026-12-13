<?php

declare(strict_types=1);

// Keep output buffered so CLI session helpers can still change the save path
// and session id while the test is running.
ob_start();

/**
 * Phase 3 registration OTP end-to-end tests.
 *
 * Runs against an isolated copy of the application and an isolated database:
 *   app      : C:\xampp\htdocs\campus-event-system-test
 *   database : campus_event_system_test
 *
 * The main application/database are never touched. Mail is caught by Mailpit.
 */

$APP_DIR = 'C:\\xampp\\htdocs\\campus-event-system-test';
$BASE_URL = 'http://localhost:8080/campus-event-system-test/Public';
$MAILPIT_URL = 'http://127.0.0.1:8025';
$DB_DSN = 'mysql:host=127.0.0.1;port=3306;dbname=campus_event_system_test;charset=utf8mb4';
$DB_USER = 'root';
$DB_PASS = '';
$TEMP_DIR = 'C:\\Users\\Rosan\\AppData\\Local\\Temp\\opencode\\phase3-http';
$WORKER_FILE = $TEMP_DIR . '\\verify_worker.php';

$TEST_NIMS = [
    '20240001', '20240002', '20240003',
    '20249901', '20249902', '20249903', '20249904', '20249905',
    '20249906', '20249907', '20249908', '20249909', '20249910',
    '20249911', '20249912', '20249913', '20249914', '20249915',
    '20249916', '20249917', '20249918',
];

/**
 * Test-app environment. DB_* is always present so removing/rewriting the mail
 * block can never make the test app fall back to the main database.
 */
function testAppEnv(string $mailHost = '127.0.0.1', int $mailPort = 1025, int $mailTimeout = 10): string
{
    global $BASE_URL;

    return implode("\n", [
        'APP_ENV=local',
        'APP_DEBUG=0',
        'APP_URL=' . $BASE_URL,
        'APP_TIMEZONE=Asia/Jakarta',
        'SESSION_SECURE=0',
        'SESSION_PATH=/campus-event-system-test/',
        'APP_HSTS=0',
        'DB_CONNECTION=mysql',
        'DB_HOST=127.0.0.1',
        'DB_PORT=3306',
        'DB_DATABASE=campus_event_system_test',
        'DB_USERNAME=root',
        'DB_PASSWORD=',
        'DB_CHARSET=utf8mb4',
        'DB_COLLATION=utf8mb4_unicode_ci',
        'LOGIN_MAX_ATTEMPTS=5',
        'LOGIN_WINDOW_SECONDS=300',
        'LOGIN_IP_MAX_ATTEMPTS=20',
        'LOGIN_IP_WINDOW_SECONDS=300',
        'LEGACY_REGISTRATION_ENABLED=0',
        'MAIL_TRANSPORT=smtp',
        'MAIL_HOST=' . $mailHost,
        'MAIL_PORT=' . $mailPort,
        'MAIL_USERNAME=',
        'MAIL_PASSWORD=',
        'MAIL_ENCRYPTION=',
        'MAIL_FROM_ADDRESS=no-reply@campus.test',
        'MAIL_FROM_NAME="Campus Event System"',
        'MAIL_TIMEOUT=' . $mailTimeout,
        'MAIL_DEBUG=0',
        '',
    ]);
}

/**
 * Idempotently adds the students required by this harness. Existing rows and
 * their data are never overwritten; only missing NIM/email pairs are inserted.
 *
 * @param array<int, array{nim: string, name: string, email: string, study_program: string}> $students
 */
function seedTestStudents(PDO $pdo, array $students): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO students (nim, name, email, study_program, is_active)
         SELECT ?, ?, ?, ?, 1 FROM DUAL
         WHERE NOT EXISTS (SELECT 1 FROM students WHERE nim = ? OR email = ?)'
    );

    foreach ($students as $student) {
        $stmt->execute([
            $student['nim'],
            $student['name'],
            $student['email'],
            $student['study_program'],
            $student['nim'],
            $student['email'],
        ]);
    }
}

$results = [];
$allOtps = [];
$allResponses = [];

if (!is_dir($TEMP_DIR) && !mkdir($TEMP_DIR, 0775, true) && !is_dir($TEMP_DIR)) {
    fwrite(STDERR, "Cannot create temp dir\n");
    exit(1);
}

function check(string $name, bool $pass, array $details = []): void
{
    global $results;

    $results[] = [
        'name' => $name,
        'pass' => $pass,
        'details' => $details,
    ];

    echo ($pass ? 'PASS' : 'FAIL') . ' - ' . $name . PHP_EOL;
}

function rememberOtp(string $otp): void
{
    global $allOtps;
    $allOtps[] = $otp;
}

function utcNow(int $offsetSeconds = 0): string
{
    return gmdate('Y-m-d H:i:s', time() + $offsetSeconds);
}

/**
 * Checks for a 6-digit value not embedded inside a larger alphanumeric token
 * (so a NIM such as 20249914 or a long CSRF token cannot create a false
 * positive during the OTP leak scan).
 */
function containsStandaloneOtp(string $haystack, string $otp): bool
{
    return preg_match('/(?<![A-Za-z0-9])' . preg_quote($otp, '/') . '(?![A-Za-z0-9])/', $haystack) === 1;
}

function clearRateLimits(string $appDir): void
{
    $files = glob($appDir . '\\Storage\\cache\\ratelimit\\*');

    if (!is_array($files)) {
        return;
    }

    foreach ($files as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}

function dbFetch(PDO $pdo, string $sql, array $params = []): ?array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

function dbCount(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
}

function dbExec(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->rowCount();
}

function resetNim(PDO $pdo, string $nim, string $email): void
{
    dbExec($pdo, 'DELETE FROM users WHERE nim = ? OR email = ?', [$nim, $email]);
    dbExec($pdo, 'DELETE FROM registration_otps WHERE nim = ?', [$nim]);
}

function sessionVerifyToken(string $appDir, string $sessionId, string $nim): ?string
{
    if ($sessionId === '' || session_status() === PHP_SESSION_ACTIVE) {
        return null;
    }

    $oldPath = session_save_path();
    session_save_path($appDir . '\\Storage\\sessions');
    session_id($sessionId);

    if (!@session_start()) {
        session_save_path($oldPath);

        return null;
    }

    $token = $_SESSION['registration_verify_tokens'][$nim] ?? null;
    session_write_close();
    session_save_path($oldPath);

    return is_string($token) && $token !== '' ? $token : null;
}

function runWorker(string $phpBinary, string $workerFile, string $appDir, string $nim, string $otp, string $token): array
{
    $command = escapeshellarg($phpBinary)
        . ' ' . escapeshellarg($workerFile)
        . ' ' . escapeshellarg($appDir)
        . ' ' . escapeshellarg($nim)
        . ' ' . escapeshellarg($otp)
        . ' ' . escapeshellarg($token);

    $descriptors = [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open($command, $descriptors, $pipes);

    if (!is_resource($process)) {
        return ['status' => 'spawn_failed', 'error' => 'proc_open failed'];
    }

    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $decoded = is_string($stdout) ? json_decode(trim($stdout), true) : null;

    return [
        'exit_code' => $exitCode,
        'stdout' => $stdout,
        'stderr' => $stderr,
        'json' => is_array($decoded) ? $decoded : null,
    ];
}

final class HttpClient
{
    public ?string $csrf = null;

    private string $cookieFile;

    public function __construct(
        private string $baseUrl,
        private string $tempDir,
        private string $label
    ) {
        $this->cookieFile = $tempDir . DIRECTORY_SEPARATOR
            . 'cookies_' . preg_replace('/[^a-z0-9]+/i', '_', $label)
            . '_' . bin2hex(random_bytes(4)) . '.txt';
    }

    public function initCsrf(): array
    {
        $response = $this->request('GET', '/api/auth/csrf', null, false);
        $this->csrf = $response['json']['data']['csrf_token'] ?? null;

        return $response;
    }

    public function get(string $path): array
    {
        return $this->request('GET', $path, null, false);
    }

    public function post(string $path, array $body, bool $withCsrf = true): array
    {
        return $this->request('POST', $path, $body, $withCsrf);
    }

    public function sessionId(): ?string
    {
        if (!is_file($this->cookieFile)) {
            return null;
        }

        $lines = file($this->cookieFile);

        if (!is_array($lines)) {
            return null;
        }

        foreach ($lines as $line) {
            if (str_starts_with($line, '#HttpOnly_')) {
                $line = substr($line, strlen('#HttpOnly_'));
            } elseif (str_starts_with($line, '#')) {
                continue;
            }

            $parts = explode("\t", rtrim($line, "\r\n"));

            if (count($parts) >= 7 && $parts[5] === 'campus_event_session') {
                return $parts[6];
            }
        }

        return null;
    }

    private function request(string $method, string $path, ?array $body, bool $withCsrf): array
    {
        global $allResponses;

        $ch = curl_init($this->baseUrl . $path);
        $headers = ['Accept: application/json'];

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($body));
        }

        if ($withCsrf && $this->csrf !== null) {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        $raw = is_string($raw) ? $raw : '';
        $allResponses[] = $raw;
        $decoded = $raw !== '' ? json_decode($raw, true) : null;

        return [
            'status' => $status,
            'json' => is_array($decoded) ? $decoded : null,
            'raw' => $raw,
            'error' => $error,
        ];
    }
}

final class Mailpit
{
    public function __construct(private string $baseUrl)
    {
    }

    public function clear(): void
    {
        $this->request('DELETE', '/api/v1/messages');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function messages(): array
    {
        $response = $this->request('GET', '/api/v1/messages');

        return is_array($response['messages'] ?? null) ? $response['messages'] : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findTo(string $email): ?array
    {
        foreach ($this->messages() as $message) {
            $recipients = is_array($message['To'] ?? null) ? $message['To'] : [];

            foreach ($recipients as $recipient) {
                if (strcasecmp((string) ($recipient['Address'] ?? ''), $email) === 0) {
                    return $message;
                }
            }
        }

        return null;
    }

    public function countTo(string $email): int
    {
        $count = 0;

        foreach ($this->messages() as $message) {
            $recipients = is_array($message['To'] ?? null) ? $message['To'] : [];

            foreach ($recipients as $recipient) {
                if (strcasecmp((string) ($recipient['Address'] ?? ''), $email) === 0) {
                    $count++;
                    break;
                }
            }
        }

        return $count;
    }

    public function otpFor(string $email, int $timeoutMs = 10000): ?string
    {
        $deadline = microtime(true) + ($timeoutMs / 1000);

        do {
            $message = $this->findTo($email);

            if ($message !== null) {
                $full = $this->request('GET', '/api/v1/message/' . (string) $message['ID']);
                $haystack = (string) ($full['Text'] ?? '') . "\n" . (string) ($full['HTML'] ?? '');

                if (preg_match('/\b(\d{6})\b/', $haystack, $matches) === 1) {
                    return $matches[1];
                }
            }

            usleep(200000);
        } while (microtime(true) < $deadline);

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $method, string $path): array
    {
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_TIMEOUT => 15,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        return [
            'status' => $status,
            'json' => is_array($decoded) ? $decoded : null,
        ] + (is_array($decoded) ? $decoded : []);
    }
}

$pdo = new PDO($DB_DSN, $DB_USER, $DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// ---------------------------------------------------------------------------
// Self-contained, idempotent seed (no manual SQL required)
// ---------------------------------------------------------------------------
seedTestStudents($pdo, [
    ['nim' => '20240001', 'name' => 'Mahasiswa Demo', 'email' => 'mahasiswa@campus.test', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20240002', 'name' => 'Budi Santoso', 'email' => 'budi.santoso@campus.test', 'study_program' => 'Sistem Informasi'],
    ['nim' => '20240003', 'name' => 'Siti Aminah', 'email' => 'siti.aminah@campus.test', 'study_program' => 'Sistem Informasi'],
    ['nim' => '20249901', 'name' => 'Attempt Limit', 'email' => 'attempt@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249902', 'name' => 'Mail Failure', 'email' => 'fail@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249903', 'name' => 'Resend Test', 'email' => 'resend@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249904', 'name' => 'Spare Four', 'email' => 'spare04@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249905', 'name' => 'Existing Account', 'email' => 'panitia@campus.test', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249906', 'name' => 'Concurrent Test', 'email' => 'concurrent@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249907', 'name' => 'Expired Test', 'email' => 'expired@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249908', 'name' => 'Spare Eight', 'email' => 'spare08@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249909', 'name' => 'Spare Nine', 'email' => 'spare09@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249910', 'name' => 'Spare Ten', 'email' => 'spare10@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249911', 'name' => 'Spare Eleven', 'email' => 'spare11@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249912', 'name' => 'Inactive Student', 'email' => 'inactive@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249913', 'name' => 'Validation Test', 'email' => 'validation@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249914', 'name' => 'Success Test', 'email' => 'success@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249915', 'name' => 'Token Binding', 'email' => 'tokenbind@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249916', 'name' => 'Spare Sixteen', 'email' => 'spare16@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249917', 'name' => 'Resend Limit', 'email' => 'resendlimit@test.local', 'study_program' => 'Teknik Informatika'],
    ['nim' => '20249918', 'name' => 'Existing Account', 'email' => 'existing.account@test.local', 'study_program' => 'Teknik Informatika'],
]);

// The account-exists lookup needs an email that already belongs to a user but
// is not itself a student email. Seed the demo Panitia account if missing.
$pdo->prepare(
    'INSERT INTO users (nim, name, email, password_hash, role)
     SELECT NULL, ?, ?, ?, ? FROM DUAL
     WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = ?)'
)->execute([
    'Panitia Demo',
    'panitia@campus.test',
    password_hash('panitia123', PASSWORD_DEFAULT),
    'panitia',
    'panitia@campus.test',
]);

// Keep the documented demo Panitia password available for later phases/tests.
$pdo->prepare('UPDATE users SET password_hash = ? WHERE email = ?')->execute([
    password_hash('panitia123', PASSWORD_DEFAULT),
    'panitia@campus.test',
]);

$activePlaceholders = implode(',', array_fill(0, count($TEST_NIMS), '?'));
dbExec($pdo, 'UPDATE students SET is_active = 1 WHERE nim IN (' . $activePlaceholders . ')', $TEST_NIMS);

// The test app must always point at the isolated database, even after the mail
// configuration is temporarily rewritten below.
file_put_contents($APP_DIR . '\\.env', testAppEnv());

$mailpit = new Mailpit($MAILPIT_URL);

// ---------------------------------------------------------------------------
// Clean isolated state
// ---------------------------------------------------------------------------
$placeholders = implode(',', array_fill(0, count($TEST_NIMS), '?'));
dbExec($pdo, 'DELETE FROM users WHERE nim IN (' . $placeholders . ')', $TEST_NIMS);
dbExec($pdo, 'DELETE FROM registration_otps WHERE nim IN (' . $placeholders . ')', $TEST_NIMS);
dbExec($pdo, "UPDATE students SET is_active = 0 WHERE nim = '20249912'");

// Synthetic account used by the "NIM already registered" lookup test. It is
// seeded here so the evidence never depends on a real student identifier.
$pdo->prepare(
    'INSERT INTO users (nim, name, email, password_hash, role)
     SELECT ?, ?, ?, ?, ? FROM DUAL
     WHERE NOT EXISTS (SELECT 1 FROM users WHERE nim = ? OR email = ?)'
)->execute([
    '20249918',
    'Existing Account',
    'existing.account@test.local',
    password_hash('panitia123', PASSWORD_DEFAULT),
    'mahasiswa',
    '20249918',
    'existing.account@test.local',
]);

$mailpit->clear();
clearRateLimits($APP_DIR);

file_put_contents($APP_DIR . '\\.env', testAppEnv());
@unlink($APP_DIR . '\\Storage\\logs\\app.log');

$workerSource = <<<'PHP'
<?php
declare(strict_types=1);

$appDir = $argv[1] ?? '';
$nim = $argv[2] ?? '';
$otp = $argv[3] ?? '';
$token = $argv[4] ?? '';

if ($appDir === '') {
    echo json_encode(['status' => 'missing_app_dir']);
    exit(1);
}

require $appDir . '/Core/autoload.php';
App\Core\Env::load($appDir . '/.env');

$dbConfig = require $appDir . '/Config/database.php';
App\Core\Database::configure($dbConfig);

try {
    $result = (new App\Models\RegistrationOtp())->verifyAndCreateUser($nim, $otp, $token, 5);
    echo json_encode($result);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class . ': ' . $exception->getMessage());
    echo json_encode(['status' => 'exception']);
    exit(1);
}
PHP;

file_put_contents($WORKER_FILE, $workerSource);

// ---------------------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------------------
$noCsrf = new HttpClient($BASE_URL, $TEMP_DIR, 'no_csrf');
$response = $noCsrf->post('/api/auth/registration/lookup', ['nim' => '20240001'], false);
check(
    'POST tanpa CSRF ditolak 403',
    $response['status'] === 403 && ($response['json']['code'] ?? '') === 'CSRF_TOKEN_INVALID',
    ['status' => $response['status'], 'code' => $response['json']['code'] ?? null]
);

$badCsrf = new HttpClient($BASE_URL, $TEMP_DIR, 'bad_csrf');
$badCsrf->initCsrf();
$badCsrf->csrf = str_repeat('x', 64);
$response = $badCsrf->post('/api/auth/registration/lookup', ['nim' => '20240001']);
check(
    'POST dengan CSRF salah ditolak 403',
    $response['status'] === 403 && ($response['json']['code'] ?? '') === 'CSRF_TOKEN_INVALID'
);

$client = new HttpClient($BASE_URL, $TEMP_DIR, 'main');
$response = $client->initCsrf();
check(
    'GET /api/auth/csrf mengembalikan token',
    $response['status'] === 200
        && is_string($client->csrf)
        && strlen($client->csrf) === 64
);

// ---------------------------------------------------------------------------
// Lookup
// ---------------------------------------------------------------------------
$response = $client->post('/api/auth/registration/lookup', ['nim' => '20240001']);
$student = $response['json']['data']['student'] ?? [];
check(
    'Lookup NIM valid mengembalikan identitas server',
    $response['status'] === 200
        && ($student['nim'] ?? '') === '20240001'
        && ($student['name'] ?? '') === 'Mahasiswa Demo'
        && str_contains((string) ($student['email_masked'] ?? ''), '@campus.test')
        && !isset($student['email']),
    ['status' => $response['status'], 'student' => $student]
);
check(
    'Lookup tidak membocorkan email plaintext',
    !str_contains($response['raw'], 'mahasiswa@campus.test')
);

$response = $client->post('/api/auth/registration/lookup', ['nim' => '99999999']);
check(
    'Lookup NIM tidak ditemukan ditolak generik',
    $response['status'] === 404
        && ($response['json']['code'] ?? '') === 'STUDENT_NOT_FOUND'
        && !isset($response['json']['data']['student'])
);

$response = $client->post('/api/auth/registration/lookup', ['nim' => '20249912']);
check(
    'Lookup NIM tidak aktif ditolak',
    $response['status'] === 404 && ($response['json']['code'] ?? '') === 'STUDENT_NOT_FOUND'
);

$response = $client->post('/api/auth/registration/lookup', ['nim' => '20249918']);
check(
    'Lookup NIM sudah terdaftar diarahkan login',
    $response['status'] === 409 && ($response['json']['code'] ?? '') === 'ACCOUNT_EXISTS'
);

$response = $client->post('/api/auth/registration/lookup', ['nim' => '20249905']);
check(
    'Lookup email yang sudah dipakai akun ditolak',
    $response['status'] === 409 && ($response['json']['code'] ?? '') === 'ACCOUNT_EXISTS'
);

$response = $client->post('/api/auth/registration/lookup', ['nim' => '']);
check(
    'Lookup NIM kosong ditolak 422',
    $response['status'] === 422 && ($response['json']['code'] ?? '') === 'VALIDATION_ERROR'
);

// ---------------------------------------------------------------------------
// Request OTP validation
// ---------------------------------------------------------------------------
$response = $client->post('/api/auth/registration/request-otp', [
    'nim' => '20249913',
    'password' => 'short',
    'password_confirmation' => 'short',
]);
check(
    'Password kurang dari 8 karakter ditolak',
    $response['status'] === 422 && isset($response['json']['errors']['password'])
);
check(
    'Validasi password tidak membuat baris OTP',
    dbCount($pdo, 'SELECT COUNT(*) FROM registration_otps WHERE nim = ?', ['20249913']) === 0
);

$response = $client->post('/api/auth/registration/request-otp', [
    'nim' => '20249913',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret124!',
]);
check(
    'Konfirmasi password tidak cocok ditolak',
    $response['status'] === 422
        && isset($response['json']['errors']['password_confirmation'])
);
check(
    'Validasi konfirmasi tidak mengirim email',
    $mailpit->countTo('validation@test.local') === 0
);

// ---------------------------------------------------------------------------
// Successful registration
// ---------------------------------------------------------------------------
$mailpit->clear();
$response = $client->post('/api/auth/registration/request-otp', [
    'nim' => '20249914',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
    'name' => 'Hacker Name',
    'email' => 'hacker@evil.test',
    'role' => 'panitia',
]);
$requestData = $response['json']['data'] ?? [];
check(
    'Permintaan OTP valid berhasil',
    $response['status'] === 200
        && isset($requestData['email_masked'])
        && (int) ($requestData['expires_in'] ?? 0) === 600
        && (int) ($requestData['resend_after'] ?? 0) === 60,
    ['status' => $response['status'], 'data' => $requestData]
);
check(
    'Respons OTP tidak memuat OTP/password/email plaintext',
    !isset($requestData['otp'])
        && !str_contains($response['raw'], 'Secret123!')
        && !str_contains($response['raw'], 'success@test.local')
);
check(
    'Permintaan OTP tidak membuat akun',
    dbCount($pdo, 'SELECT COUNT(*) FROM users WHERE nim = ?', ['20249914']) === 0
);

$otpRow = dbFetch($pdo, 'SELECT * FROM registration_otps WHERE nim = ?', ['20249914']);
check(
    'Baris OTP tersimpan dengan hash dan status pending',
    is_array($otpRow)
        && $otpRow['email'] === 'success@test.local'
        && $otpRow['password_hash'] !== 'Secret123!'
        && password_verify('Secret123!', (string) $otpRow['password_hash'])
        && $otpRow['otp_hash'] !== ''
        && $otpRow['consumed_at'] === null
        && (int) $otpRow['attempts'] === 0
        && (int) $otpRow['sent_count'] === 1
);

$expiresAt = is_array($otpRow) ? strtotime((string) $otpRow['expires_at'] . ' UTC') : false;
$lastSentAt = is_array($otpRow) ? strtotime((string) $otpRow['last_sent_at'] . ' UTC') : false;
check(
    'Masa berlaku OTP 10 menit (UTC-safe)',
    is_int($expiresAt) && is_int($lastSentAt) && abs(($expiresAt - $lastSentAt) - 600) <= 2,
    ['delta' => is_int($expiresAt) && is_int($lastSentAt) ? $expiresAt - $lastSentAt : null]
);

$otp = $mailpit->otpFor('success@test.local');
check('Email OTP diterima Mailpit dengan 6 digit', is_string($otp) && preg_match('/^\d{6}$/', $otp) === 1);

if (is_string($otp)) {
    rememberOtp($otp);
    check(
        'OTP tersimpan sebagai hash yang valid',
        is_array($otpRow) && password_verify($otp, (string) $otpRow['otp_hash'])
    );
    check('OTP tidak muncul pada respons API', !containsStandaloneOtp($response['raw'], $otp));

    $response = $client->post('/api/auth/registration/verify', [
        'nim' => '20249914',
        'otp' => $otp,
        'name' => 'Hacker Name',
        'email' => 'hacker@evil.test',
        'role' => 'panitia',
    ]);
    $createdUser = $response['json']['data']['user'] ?? [];
    check(
        'Verifikasi OTP benar membuat akun dan mengarahkan login',
        $response['status'] === 201
            && ($createdUser['nim'] ?? '') === '20249914'
            && ($createdUser['name'] ?? '') === 'Success Test'
            && ($createdUser['email'] ?? '') === 'success@test.local'
            && ($createdUser['role'] ?? '') === 'mahasiswa'
            && str_ends_with((string) ($response['json']['data']['redirect'] ?? ''), '/login'),
        ['status' => $response['status'], 'user' => $createdUser]
    );
    check('Respons verifikasi tidak membocorkan password_hash', !str_contains($response['raw'], 'password_hash'));

    $userRow = dbFetch($pdo, 'SELECT * FROM users WHERE nim = ?', ['20249914']);
    check(
        'Akun memakai nama/email dari students dan password ter-hash',
        is_array($userRow)
            && $userRow['name'] === 'Success Test'
            && $userRow['email'] === 'success@test.local'
            && $userRow['role'] === 'mahasiswa'
            && password_verify('Secret123!', (string) $userRow['password_hash'])
            && $userRow['name'] !== 'Hacker Name'
            && $userRow['email'] !== 'hacker@evil.test'
    );

    $consumedRow = dbFetch($pdo, 'SELECT consumed_at, attempts FROM registration_otps WHERE nim = ?', ['20249914']);
    check(
        'OTP ditandai sudah digunakan setelah verifikasi',
        is_array($consumedRow) && $consumedRow['consumed_at'] !== null
    );

    $me = $client->get('/api/auth/me');
    check('Verifikasi tidak melakukan auto-login', $me['status'] === 401);

    $login = $client->post('/api/auth/login', [
        'identifier' => '20249914',
        'password' => 'Secret123!',
    ]);
    $client->csrf = $login['json']['data']['csrf_token'] ?? $client->csrf;
    check(
        'Akun hasil registrasi dapat login dengan password',
        $login['status'] === 200 && ($login['json']['data']['user']['nim'] ?? '') === '20249914'
    );
}

$response = $client->post('/api/auth/registration/lookup', ['nim' => '20249914']);
check(
    'Lookup NIM yang sudah terdaftar setelah registrasi ditolak',
    $response['status'] === 409 && ($response['json']['code'] ?? '') === 'ACCOUNT_EXISTS'
);

$response = $client->post('/api/auth/registration/request-otp', [
    'nim' => '20249914',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
]);
check(
    'Permintaan OTP ulang untuk NIM terdaftar ditolak',
    $response['status'] === 409 && ($response['json']['code'] ?? '') === 'ACCOUNT_EXISTS'
);
check(
    'Registrasi ganda tidak menambah akun',
    dbCount($pdo, 'SELECT COUNT(*) FROM users WHERE nim = ?', ['20249914']) === 1
);

// ---------------------------------------------------------------------------
// Verify token binding to the requesting browser
// ---------------------------------------------------------------------------
resetNim($pdo, '20249915', 'tokenbind@test.local');
$mailpit->clear();
$sessionA = new HttpClient($BASE_URL, $TEMP_DIR, 'token_a');
$sessionA->initCsrf();
$response = $sessionA->post('/api/auth/registration/request-otp', [
    'nim' => '20249915',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
]);
$otp = $mailpit->otpFor('tokenbind@test.local');

if (is_string($otp)) {
    rememberOtp($otp);

    $sessionB = new HttpClient($BASE_URL, $TEMP_DIR, 'token_b');
    $sessionB->initCsrf();
    $response = $sessionB->post('/api/auth/registration/verify', [
        'nim' => '20249915',
        'otp' => $otp,
    ]);
    check(
        'Verifikasi dari browser lain ditolak (verify token binding)',
        $response['status'] === 403
            && ($response['json']['code'] ?? '') === 'REGISTRATION_SESSION_INVALID'
    );
    check(
        'Binding token gagal tidak membuat akun',
        dbCount($pdo, 'SELECT COUNT(*) FROM users WHERE nim = ?', ['20249915']) === 0
    );

    $response = $sessionA->post('/api/auth/registration/verify', [
        'nim' => '20249915',
        'otp' => $otp,
    ]);
    check(
        'Verifikasi dari browser asal berhasil',
        $response['status'] === 201
            && ($response['json']['data']['user']['nim'] ?? '') === '20249915'
    );

    $response = $sessionA->post('/api/auth/registration/verify', [
        'nim' => '20249915',
        'otp' => $otp,
    ]);
    check(
        'OTP tidak dapat dipakai ulang setelah akun dibuat',
        $response['status'] === 403 || $response['status'] === 409
    );
    check(
        'Pemakaian ulang OTP tidak membuat akun kedua',
        dbCount($pdo, 'SELECT COUNT(*) FROM users WHERE nim = ?', ['20249915']) === 1
    );
} else {
    check('Email token binding diterima Mailpit', false);
}

// ---------------------------------------------------------------------------
// Expired OTP
// ---------------------------------------------------------------------------
resetNim($pdo, '20249907', 'expired@test.local');
$expiredClient = new HttpClient($BASE_URL, $TEMP_DIR, 'expired');
$expiredClient->initCsrf();
$mailpit->clear();
$expiredClient->post('/api/auth/registration/request-otp', [
    'nim' => '20249907',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
]);
$otp = $mailpit->otpFor('expired@test.local');

if (is_string($otp)) {
    rememberOtp($otp);
    dbExec($pdo, 'UPDATE registration_otps SET expires_at = ? WHERE nim = ?', [utcNow(-60), '20249907']);
    $response = $expiredClient->post('/api/auth/registration/verify', [
        'nim' => '20249907',
        'otp' => $otp,
    ]);
    check(
        'OTP kedaluwarsa ditolak',
        $response['status'] === 422 && ($response['json']['code'] ?? '') === 'OTP_EXPIRED'
    );
    check(
        'Percobaan OTP kedaluwarsa tidak membuat akun',
        dbCount($pdo, 'SELECT COUNT(*) FROM users WHERE nim = ?', ['20249907']) === 0
    );
} else {
    check('Email OTP kedaluwarsa diterima Mailpit', false);
}

// ---------------------------------------------------------------------------
// Attempt limit, then resend resets attempts
// ---------------------------------------------------------------------------
resetNim($pdo, '20249901', 'attempt@test.local');
$attemptClient = new HttpClient($BASE_URL, $TEMP_DIR, 'attempts');
$attemptClient->initCsrf();
$mailpit->clear();
$attemptClient->post('/api/auth/registration/request-otp', [
    'nim' => '20249901',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
]);
$otp = $mailpit->otpFor('attempt@test.local');

if (is_string($otp)) {
    rememberOtp($otp);
    $wrongOtp = $otp === '000000' ? '111111' : '000000';
    $remainingExpected = [4, 3, 2, 1];
    $attemptsOk = true;

    for ($i = 1; $i <= 4; $i++) {
        $response = $attemptClient->post('/api/auth/registration/verify', [
            'nim' => '20249901',
            'otp' => $wrongOtp,
        ]);

        if (
            $response['status'] !== 422
            || ($response['json']['code'] ?? '') !== 'OTP_INVALID'
            || (int) ($response['json']['data']['remaining_attempts'] ?? -1) !== $remainingExpected[$i - 1]
        ) {
            $attemptsOk = false;
        }
    }

    check('Empat OTP salah pertama ditolak dengan sisa percobaan benar', $attemptsOk);

    $response = $attemptClient->post('/api/auth/registration/verify', [
        'nim' => '20249901',
        'otp' => $wrongOtp,
    ]);
    check(
        'Percobaan kelima salah mengunci verifikasi',
        $response['status'] === 429 && ($response['json']['code'] ?? '') === 'OTP_ATTEMPTS_EXCEEDED'
    );

    $response = $attemptClient->post('/api/auth/registration/verify', [
        'nim' => '20249901',
        'otp' => $otp,
    ]);
    check(
        'OTP benar tetap ditolak setelah batas percobaan',
        $response['status'] === 429 && ($response['json']['code'] ?? '') === 'OTP_ATTEMPTS_EXCEEDED'
    );
    check(
        'Batas percobaan tidak membuat akun',
        dbCount($pdo, 'SELECT COUNT(*) FROM users WHERE nim = ?', ['20249901']) === 0
    );

    $row = dbFetch($pdo, 'SELECT attempts FROM registration_otps WHERE nim = ?', ['20249901']);
    check('Jumlah percobaan tersimpan = 5', is_array($row) && (int) $row['attempts'] === 5);

    dbExec(
        $pdo,
        'UPDATE registration_otps SET last_sent_at = ?, sent_window_start = ? WHERE nim = ?',
        [utcNow(-120), utcNow(-120), '20249901']
    );
    $response = $attemptClient->post('/api/auth/registration/resend-otp', ['nim' => '20249901']);
    $newOtp = $mailpit->otpFor('attempt@test.local');

    $row = dbFetch($pdo, 'SELECT attempts, sent_count FROM registration_otps WHERE nim = ?', ['20249901']);
    check(
        'Resend setelah terkunci mereset percobaan',
        $response['status'] === 200
            && is_array($row)
            && (int) $row['attempts'] === 0
            && (int) $row['sent_count'] === 2
    );

    if (is_string($newOtp) && $newOtp !== $otp) {
        rememberOtp($newOtp);
        $response = $attemptClient->post('/api/auth/registration/verify', [
            'nim' => '20249901',
            'otp' => $newOtp,
        ]);
        check(
            'OTP baru setelah resend dapat diverifikasi',
            $response['status'] === 201
                && ($response['json']['data']['user']['nim'] ?? '') === '20249901'
        );
        check(
            'Verifikasi setelah resend membuat tepat satu akun',
            dbCount($pdo, 'SELECT COUNT(*) FROM users WHERE nim = ?', ['20249901']) === 1
        );
    } else {
        check('OTP baru setelah resend diterima Mailpit', false);
    }
} else {
    check('Email OTP batas percobaan diterima Mailpit', false);
}

// ---------------------------------------------------------------------------
// Resend cooldown
// ---------------------------------------------------------------------------
resetNim($pdo, '20249903', 'resend@test.local');
$resendClient = new HttpClient($BASE_URL, $TEMP_DIR, 'resend');
$resendClient->initCsrf();
$mailpit->clear();
$resendClient->post('/api/auth/registration/request-otp', [
    'nim' => '20249903',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
]);
$otp1 = $mailpit->otpFor('resend@test.local');
$rowBefore = dbFetch($pdo, 'SELECT otp_hash, sent_count, last_sent_at FROM registration_otps WHERE nim = ?', ['20249903']);

if (is_string($otp1)) {
    rememberOtp($otp1);
    $countBefore = $mailpit->countTo('resend@test.local');
    $response = $resendClient->post('/api/auth/registration/resend-otp', ['nim' => '20249903']);
    $retryAfter = (int) ($response['json']['data']['retry_after'] ?? 0);
    $rowAfter = dbFetch($pdo, 'SELECT otp_hash, sent_count FROM registration_otps WHERE nim = ?', ['20249903']);

    check(
        'Resend dalam cooldown 60 detik ditolak',
        $response['status'] === 429
            && ($response['json']['code'] ?? '') === 'OTP_COOLDOWN'
            && $retryAfter > 0
            && $retryAfter <= 60
    );
    check(
        'Cooldown tidak mengganti OTP atau menambah hitungan kirim',
        is_array($rowBefore)
            && is_array($rowAfter)
            && $rowBefore['otp_hash'] === $rowAfter['otp_hash']
            && (int) $rowBefore['sent_count'] === (int) $rowAfter['sent_count']
    );
    check(
        'Cooldown tidak mengirim email baru',
        $mailpit->countTo('resend@test.local') === $countBefore
    );

    dbExec(
        $pdo,
        'UPDATE registration_otps SET last_sent_at = ?, sent_window_start = ? WHERE nim = ?',
        [utcNow(-120), utcNow(-120), '20249903']
    );
    $response = $resendClient->post('/api/auth/registration/resend-otp', ['nim' => '20249903']);
    $otp2 = $mailpit->otpFor('resend@test.local');
    $rowAfterResend = dbFetch($pdo, 'SELECT otp_hash, sent_count, attempts FROM registration_otps WHERE nim = ?', ['20249903']);

    check(
        'Resend setelah cooldown berhasil dan mengganti OTP',
        $response['status'] === 200
            && is_string($otp2)
            && $otp2 !== $otp1
            && is_array($rowAfterResend)
            && $rowBefore['otp_hash'] !== $rowAfterResend['otp_hash']
            && (int) $rowAfterResend['sent_count'] === 2
            && (int) $rowAfterResend['attempts'] === 0
    );

    if (is_string($otp2)) {
        rememberOtp($otp2);
        $oldResponse = $resendClient->post('/api/auth/registration/verify', [
            'nim' => '20249903',
            'otp' => $otp1,
        ]);
        check(
            'OTP lama tidak valid setelah resend',
            $oldResponse['status'] === 422 && ($oldResponse['json']['code'] ?? '') === 'OTP_INVALID'
        );

        $newResponse = $resendClient->post('/api/auth/registration/verify', [
            'nim' => '20249903',
            'otp' => $otp2,
        ]);
        check(
            'OTP baru setelah resend valid',
            $newResponse['status'] === 201
                && ($newResponse['json']['data']['user']['nim'] ?? '') === '20249903'
        );
    }
} else {
    check('Email OTP resend diterima Mailpit', false);
}

// ---------------------------------------------------------------------------
// Hourly send limit
// ---------------------------------------------------------------------------
resetNim($pdo, '20249917', 'resendlimit@test.local');
$limitClient = new HttpClient($BASE_URL, $TEMP_DIR, 'hourly');
$limitClient->initCsrf();
$mailpit->clear();
$limitClient->post('/api/auth/registration/request-otp', [
    'nim' => '20249917',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
]);
$limitOtp = $mailpit->otpFor('resendlimit@test.local');
$countAfterFirst = $mailpit->countTo('resendlimit@test.local');
dbExec(
    $pdo,
    'UPDATE registration_otps SET sent_count = 5, sent_window_start = ?, last_sent_at = ? WHERE nim = ?',
    [utcNow(0), utcNow(-120), '20249917']
);
$response = $limitClient->post('/api/auth/registration/resend-otp', ['nim' => '20249917']);
check(
    'Batas kirim OTP per jam menolak resend',
    $response['status'] === 429
        && ($response['json']['code'] ?? '') === 'OTP_HOURLY_LIMIT'
        && (int) ($response['json']['data']['retry_after'] ?? 0) > 0
);
$response = $limitClient->post('/api/auth/registration/request-otp', [
    'nim' => '20249917',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
]);
check(
    'Batas kirim OTP per jam menolak permintaan OTP baru',
    $response['status'] === 429 && ($response['json']['code'] ?? '') === 'OTP_HOURLY_LIMIT'
);
check(
    'Batas kirim per jam tidak mengirim email tambahan',
    $countAfterFirst === 1 && $mailpit->countTo('resendlimit@test.local') === 1
);

// ---------------------------------------------------------------------------
// Email delivery failure
// ---------------------------------------------------------------------------
resetNim($pdo, '20249902', 'fail@test.local');
$failClient = new HttpClient($BASE_URL, $TEMP_DIR, 'mailfail');
$failClient->initCsrf();
$mailpit->clear();

file_put_contents($APP_DIR . '\\.env', testAppEnv('127.0.0.1', 1026, 2));

$response = $failClient->post('/api/auth/registration/request-otp', [
    'nim' => '20249902',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
]);

check(
    'Kegagalan email ditolak dengan pesan generik 502',
    $response['status'] === 502
        && ($response['json']['code'] ?? '') === 'EMAIL_DELIVERY_FAILED'
        && !str_contains($response['raw'], 'Secret123!')
        && !str_contains($response['raw'], 'fail@test.local')
);
check(
    'Kegagalan email tidak menyisakan baris OTP',
    dbCount($pdo, 'SELECT COUNT(*) FROM registration_otps WHERE nim = ?', ['20249902']) === 0
);
check(
    'Kegagalan email tidak membuat akun',
    dbCount($pdo, 'SELECT COUNT(*) FROM users WHERE nim = ?', ['20249902']) === 0
);
check('Kegagalan email tidak mengirim pesan', $mailpit->countTo('fail@test.local') === 0);

file_put_contents($APP_DIR . '\\.env', testAppEnv());

$response = $failClient->post('/api/auth/registration/request-otp', [
    'nim' => '20249902',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
]);
$otp = $mailpit->otpFor('fail@test.local');
check(
    'Setelah konfigurasi email dipulihkan, OTP terkirim',
    $response['status'] === 200 && is_string($otp)
);

if (is_string($otp)) {
    rememberOtp($otp);
}

// ---------------------------------------------------------------------------
// Concurrent verification (transaction + row locking)
// ---------------------------------------------------------------------------
resetNim($pdo, '20249906', 'concurrent@test.local');
$concurrentClient = new HttpClient($BASE_URL, $TEMP_DIR, 'concurrent');
$concurrentClient->initCsrf();
$mailpit->clear();
$concurrentClient->post('/api/auth/registration/request-otp', [
    'nim' => '20249906',
    'password' => 'Secret123!',
    'password_confirmation' => 'Secret123!',
]);
$otp = $mailpit->otpFor('concurrent@test.local');
$sessionId = $concurrentClient->sessionId();
$token = $sessionId !== null ? sessionVerifyToken($APP_DIR, $sessionId, '20249906') : null;

check(
    'Sesi menyimpan verify token untuk request OTP',
    is_string($token) && strlen($token) === 64
);

if (is_string($otp) && is_string($token)) {
    rememberOtp($otp);

    $command = escapeshellarg(PHP_BINARY)
        . ' ' . escapeshellarg($WORKER_FILE)
        . ' ' . escapeshellarg($APP_DIR)
        . ' ' . escapeshellarg('20249906')
        . ' ' . escapeshellarg($otp)
        . ' ' . escapeshellarg($token);

    $descriptors = [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $processA = proc_open($command, $descriptors, $pipesA);
    $processB = proc_open($command, $descriptors, $pipesB);

    $stdoutA = is_resource($processA) ? stream_get_contents($pipesA[1]) : '';
    $stderrA = is_resource($processA) ? stream_get_contents($pipesA[2]) : '';
    $stdoutB = is_resource($processB) ? stream_get_contents($pipesB[1]) : '';
    $stderrB = is_resource($processB) ? stream_get_contents($pipesB[2]) : '';

    if (is_resource($processA)) {
        fclose($pipesA[1]);
        fclose($pipesA[2]);
        proc_close($processA);
    }

    if (is_resource($processB)) {
        fclose($pipesB[1]);
        fclose($pipesB[2]);
        proc_close($processB);
    }

    $resultA = json_decode(trim((string) $stdoutA), true);
    $resultB = json_decode(trim((string) $stdoutB), true);
    $statuses = [
        is_array($resultA) ? (string) ($resultA['status'] ?? '') : 'invalid',
        is_array($resultB) ? (string) ($resultB['status'] ?? '') : 'invalid',
    ];
    sort($statuses);

    check(
        'Dua verifikasi bersamaan hanya membuat satu akun',
        $statuses[0] === 'consumed'
            && $statuses[1] === 'created'
            && dbCount($pdo, 'SELECT COUNT(*) FROM users WHERE nim = ?', ['20249906']) === 1,
        ['statuses' => $statuses, 'stderrA' => trim((string) $stderrA), 'stderrB' => trim((string) $stderrB)]
    );

    $response = $concurrentClient->post('/api/auth/registration/verify', [
        'nim' => '20249906',
        'otp' => $otp,
    ]);
    check(
        'Verifikasi ulang setelah konkurensi tidak membuat akun kedua',
        ($response['status'] === 409 || $response['status'] === 403)
            && dbCount($pdo, 'SELECT COUNT(*) FROM users WHERE nim = ?', ['20249906']) === 1
    );
} else {
    check('Email OTP konkurensi diterima Mailpit', false);
}

// ---------------------------------------------------------------------------
// Verify input/session guards
// ---------------------------------------------------------------------------
$guardClient = new HttpClient($BASE_URL, $TEMP_DIR, 'guard');
$guardClient->initCsrf();
$response = $guardClient->post('/api/auth/registration/verify', [
    'nim' => '20249914',
    'otp' => 'abcdef',
]);
check(
    'Format OTP bukan 6 digit ditolak 422',
    $response['status'] === 422 && isset($response['json']['errors']['otp'])
);

$response = $guardClient->post('/api/auth/registration/verify', [
    'nim' => '20249914',
    'otp' => '123456',
]);
check(
    'Verifikasi tanpa sesi permintaan OTP ditolak 403',
    $response['status'] === 403
        && ($response['json']['code'] ?? '') === 'REGISTRATION_SESSION_INVALID'
);

$response = $guardClient->post('/api/auth/registration/resend-otp', ['nim' => '20249914']);
check(
    'Resend tanpa sesi permintaan OTP ditolak 403',
    $response['status'] === 403
        && ($response['json']['code'] ?? '') === 'REGISTRATION_SESSION_INVALID'
);

// ---------------------------------------------------------------------------
// Rate limiting (lookup per IP)
// ---------------------------------------------------------------------------
clearRateLimits($APP_DIR);
$rateClient = new HttpClient($BASE_URL, $TEMP_DIR, 'ratelimit');
$rateClient->initCsrf();
$lastStatus = 0;
$lastCode = '';

for ($i = 1; $i <= 21; $i++) {
    $response = $rateClient->post('/api/auth/registration/lookup', ['nim' => '20240001']);
    $lastStatus = $response['status'];
    $lastCode = (string) ($response['json']['code'] ?? '');

    if ($i < 21 && $response['status'] === 429) {
        break;
    }
}

check(
    'Rate limit lookup per IP berlaku setelah batas',
    $lastStatus === 429
        && $lastCode === 'RATE_LIMITED'
        && (int) ($response['json']['data']['retry_after'] ?? 0) > 0,
    ['status' => $lastStatus, 'code' => $lastCode]
);

// ---------------------------------------------------------------------------
// Leakage checks
// ---------------------------------------------------------------------------
$leakResponses = [];

foreach ($allOtps as $knownOtp) {
    foreach ($allResponses as $index => $rawResponse) {
        if (containsStandaloneOtp($rawResponse, $knownOtp)) {
            $leakResponses[] = 'response#' . $index;
        }
    }
}

check(
    'Tidak ada nilai OTP pada seluruh respons API',
    $leakResponses === [],
    ['leaks' => array_values(array_unique($leakResponses))]
);

$logFile = $APP_DIR . '\Storage\logs\app.log';
$logContents = is_file($logFile) ? (string) file_get_contents($logFile) : '';
$leakLog = false;

foreach ($allOtps as $knownOtp) {
    if (containsStandaloneOtp($logContents, $knownOtp)) {
        $leakLog = true;
    }
}

check('Tidak ada OTP plaintext pada log aplikasi', !$leakLog);
check('Tidak ada password plaintext pada log aplikasi', !str_contains($logContents, 'Secret123!'));
check(
    'File .env uji mengarah ke database uji',
    is_file($APP_DIR . '\\.env')
        && str_contains((string) file_get_contents($APP_DIR . '\\.env'), 'DB_DATABASE=campus_event_system_test')
);

// ---------------------------------------------------------------------------
// Summary
// ---------------------------------------------------------------------------
$total = count($results);
$passed = count(array_filter($results, static fn (array $result): bool => $result['pass'] === true));
$failed = $total - $passed;

$summary = [
    'timestamp' => date('c'),
    'base_url' => $BASE_URL,
    'database' => 'campus_event_system_test',
    'total' => $total,
    'passed' => $passed,
    'failed' => $failed,
    'verdict' => $failed === 0 ? 'LULUS' : 'GAGAL',
    'otp_values_collected' => count($allOtps),
    'checks' => $results,
];

file_put_contents(
    __DIR__ . DIRECTORY_SEPARATOR . 'result.json',
    (string) json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
);

echo PHP_EOL . "TOTAL={$total} PASSED={$passed} FAILED={$failed} VERDICT={$summary['verdict']}" . PHP_EOL;

if (ob_get_level() > 0) {
    ob_end_flush();
}

exit($failed === 0 ? 0 : 1);
