<?php

declare(strict_types=1);

/**
 * Phase 5 - Final security & regression audit.
 *
 * Runs against the isolated test copy only:
 *   app      : C:\xampp\htdocs\campus-event-system-test
 *   database : campus_event_system_test
 *
 * The main application and main database are never modified. Every check
 * records evidence into result.json.
 */

ob_start();

$APP_DIR = 'C:\\xampp\\htdocs\\campus-event-system-test';
$MAIN_APP_DIR = 'C:\\xampp\\htdocs\\campus-event-system';
$BASE_URL = 'http://localhost:8080/campus-event-system-test/Public';
$MAIN_URL = 'http://localhost:8080/campus-event-system/Public';
$DB_DSN = 'mysql:host=127.0.0.1;port=3306;dbname=campus_event_system_test;charset=utf8mb4';
$DB_USER = 'root';
$DB_PASS = '';
$MAIN_DSN = 'mysql:host=127.0.0.1;port=3306;dbname=campus_event_system;charset=utf8mb4';
$TEMP_DIR = 'C:\\Users\\Rosan\\AppData\\Local\\Temp\\opencode\\phase5-http';
$RESULT_FILE = __DIR__ . '/result.json';

if (!is_dir($TEMP_DIR)) {
    mkdir($TEMP_DIR, 0775, true);
}

$results = [];
$findings = [];

function check(string $name, bool $pass, array $details = []): void
{
    global $results;
    $results[] = ['name' => $name, 'pass' => $pass, 'details' => $details];
    $suffix = $details === [] ? '' : ' :: ' . json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    echo ($pass ? 'PASS' : 'FAIL') . ' - ' . $name . $suffix . PHP_EOL;
}

function finding(string $id, string $title, string $risk, string $location, string $recommendation): void
{
    global $findings;
    $findings[] = [
        'id' => $id,
        'title' => $title,
        'risk' => $risk,
        'location' => $location,
        'recommendation' => $recommendation,
    ];
}

function db(): PDO
{
    global $DB_DSN, $DB_USER, $DB_PASS;
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $pdo = new PDO($DB_DSN, $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    return $pdo;
}

function mainDb(): PDO
{
    global $MAIN_DSN, $DB_USER, $DB_PASS;
    return new PDO($MAIN_DSN, $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

function dbExec(string $sql, array $params = []): int
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->rowCount();
}

function dbFetch(string $sql, array $params = []): ?array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

function dbCount(string $sql, array $params = []): int
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
}

function snapshotCounts(PDO $pdo, string $dbName): array
{
    $tables = ['users', 'students', 'registration_otps', 'events', 'tickets', 'student_activations'];
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = (int) $pdo->query("SELECT COUNT(*) FROM `{$dbName}`.`{$table}`")->fetchColumn();
    }

    return $counts;
}

final class HttpClient
{
    public ?string $csrf = null;

    /** @var array<int, string> */
    public array $lastHeaders = [];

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
        $response = $this->request('GET', '/api/auth/csrf');
        $this->csrf = $response['json']['data']['csrf_token'] ?? null;

        return $response;
    }

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $body, bool $withCsrf = true): array
    {
        return $this->request('POST', $path, $body, $withCsrf);
    }

    public function put(string $path, array $body, bool $withCsrf = true): array
    {
        return $this->request('PUT', $path, $body, $withCsrf);
    }

    public function delete(string $path, bool $withCsrf = true): array
    {
        return $this->request('DELETE', $path, null, $withCsrf);
    }

    public function login(string $identifier, string $password): array
    {
        if ($this->csrf === null) {
            $this->initCsrf();
        }
        $payload = ['identifier' => $identifier, 'password' => $password];
        $response = $this->post('/api/auth/login', $payload);
        if (($response['json']['code'] ?? '') === 'CSRF_TOKEN_INVALID') {
            $this->initCsrf();
            $response = $this->post('/api/auth/login', $payload);
        }
        $newToken = $response['json']['data']['csrf_token'] ?? null;
        if (is_string($newToken) && $newToken !== '') {
            $this->csrf = $newToken;
        }

        return $response;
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

    public function sessionSetCookie(): ?string
    {
        foreach ($this->lastHeaders as $header) {
            if (stripos($header, 'Set-Cookie:') === 0
                && stripos($header, 'campus_event_session=') !== false) {
                return $header;
            }
        }

        return null;
    }

    public function header(string $name): ?string
    {
        foreach ($this->lastHeaders as $header) {
            $pos = strpos($header, ':');
            if ($pos === false) {
                continue;
            }
            if (strcasecmp(trim(substr($header, 0, $pos)), $name) === 0) {
                return trim(substr($header, $pos + 1));
            }
        }

        return null;
    }

    private function request(string $method, string $path, ?array $body = null, bool $withCsrf = false): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $headers = ['Accept: application/json'];

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($body));
        }

        if ($withCsrf && $this->csrf !== null) {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }

        $this->lastHeaders = [];

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HEADERFUNCTION => function ($ch, string $line): int {
                $trimmed = trim($line);
                if ($trimmed !== '') {
                    $this->lastHeaders[] = $trimmed;
                }

                return strlen($line);
            },
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $error = curl_error($ch);
        curl_close($ch);

        $raw = is_string($raw) ? $raw : '';
        $decoded = $raw !== '' ? json_decode($raw, true) : null;

        return [
            'status' => $status,
            'json' => is_array($decoded) ? $decoded : null,
            'raw' => $raw,
            'content_type' => $contentType,
            'headers' => $this->lastHeaders,
            'error' => $error,
        ];
    }
}

function webStatus(string $url): int
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 20,
    ]);
    curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return $status;
}

$pdo = db();
$mainPdo = mainDb();
$mainBefore = snapshotCounts($mainPdo, 'campus_event_system');

// ---------------------------------------------------------------------------
// Deterministic isolated state
// ---------------------------------------------------------------------------
dbExec("DELETE t FROM tickets t INNER JOIN events e ON e.id = t.event_id WHERE e.name LIKE 'Phase5 %' OR e.name LIKE 'XSS Phase5%'");
dbExec("DELETE FROM tickets WHERE user_id IN (SELECT id FROM users WHERE nim LIKE '202500%' OR email = 'panitia2@test.local')");
dbExec("DELETE FROM events WHERE name LIKE 'Phase5 %' OR name LIKE 'XSS Phase5%'");
dbExec("DELETE FROM registration_otps WHERE nim LIKE '202500%'");
dbExec("DELETE FROM users WHERE nim LIKE '202500%' OR email = 'panitia2@test.local'");
dbExec("DELETE FROM students WHERE nim LIKE '202500%'");

$students = [
    ['20250001', 'Alpha Tester', 'alpha.tester@test.local', 'Teknik Informatika'],
    ['20250002', 'Beta Tester', 'beta.tester@test.local', 'Sistem Informasi'],
    ['20250003', 'Gamma Tester', 'gamma.tester@test.local', 'Teknik Komputer'],
];
$studentStmt = $pdo->prepare(
    'INSERT INTO students (nim, name, email, study_program, is_active) VALUES (?, ?, ?, ?, 1)'
);
foreach ($students as $student) {
    $studentStmt->execute($student);
}

$users = [
    ['20250001', 'Alpha Tester', 'alpha.tester@test.local', 'mahasiswa', 'TestPass123!'],
    ['20250002', 'Beta Tester', 'beta.tester@test.local', 'mahasiswa', 'TestPass123!'],
    ['20250003', 'Gamma Tester', 'gamma.tester@test.local', 'mahasiswa', 'TestPass123!'],
    [null, 'Panitia Dua', 'panitia2@test.local', 'panitia', 'PanitiaPass123!'],
];
$userStmt = $pdo->prepare(
    'INSERT INTO users (nim, name, email, password_hash, role) VALUES (?, ?, ?, ?, ?)'
);
foreach ($users as $user) {
    $userStmt->execute([
        $user[0], $user[1], $user[2], password_hash($user[4], PASSWORD_DEFAULT), $user[3],
    ]);
}
// Guarantee the demo Panitia password used by the audit in the isolated DB only.
$pdo->prepare('UPDATE users SET password_hash = ? WHERE email = ?')
    ->execute([password_hash('panitia123', PASSWORD_DEFAULT), 'panitia@campus.test']);

dbExec("UPDATE students SET is_active = 0 WHERE nim = '20249912'");

$sessionsDir = $APP_DIR . '\\Storage\\sessions';
$ratelimitDir = $APP_DIR . '\\Storage\\cache\\ratelimit';
foreach (glob($sessionsDir . '\\sess_*') ?: [] as $file) {
    @unlink($file);
}
foreach (glob($ratelimitDir . '\\*') ?: [] as $file) {
    if (is_file($file)) {
        @unlink($file);
    }
}

$mainUser = (new HttpClient($BASE_URL, $TEMP_DIR, 'main_user'))->login('20250001', 'TestPass123!');
check(
    'Login Mahasiswa uji berhasil (setup)',
    $mainUser['status'] === 200 && ($mainUser['json']['data']['user']['nim'] ?? '') === '20250001',
    ['status' => $mainUser['status']]
);

// ---------------------------------------------------------------------------
// CSRF and session lifecycle
// ---------------------------------------------------------------------------
$anon = new HttpClient($BASE_URL, $TEMP_DIR, 'anon');
$csrf = $anon->initCsrf();
check(
    'GET /api/auth/csrf mengembalikan token 64 hex',
    $csrf['status'] === 200 && is_string($anon->csrf) && preg_match('/^[a-f0-9]{64}$/', $anon->csrf) === 1
);

$noCsrf = new HttpClient($BASE_URL, $TEMP_DIR, 'no_csrf');
$response = $noCsrf->post('/api/auth/login', ['identifier' => '20250001', 'password' => 'TestPass123!'], false);
check(
    'Login tanpa CSRF ditolak 403',
    $response['status'] === 403 && ($response['json']['code'] ?? '') === 'CSRF_TOKEN_INVALID',
    ['status' => $response['status'], 'code' => $response['json']['code'] ?? '']
);

$badCsrf = new HttpClient($BASE_URL, $TEMP_DIR, 'bad_csrf');
$badCsrf->initCsrf();
$badCsrf->csrf = str_repeat('x', 64);
$response = $badCsrf->post('/api/auth/login', ['identifier' => '20250001', 'password' => 'TestPass123!']);
check(
    'Login dengan CSRF salah ditolak 403',
    $response['status'] === 403 && ($response['json']['code'] ?? '') === 'CSRF_TOKEN_INVALID',
    ['status' => $response['status']]
);

$wrongPass = new HttpClient($BASE_URL, $TEMP_DIR, 'wrong_pass');
$wrongPass->initCsrf();
$response = $wrongPass->post('/api/auth/login', ['identifier' => '20250001', 'password' => 'SalahBanget123!']);
check(
    'Login password salah ditolak 401',
    $response['status'] === 401 && ($response['json']['code'] ?? '') === 'INVALID_CREDENTIALS',
    ['status' => $response['status'], 'code' => $response['json']['code'] ?? '']
);

$alpha = new HttpClient($BASE_URL, $TEMP_DIR, 'alpha');
$alpha->initCsrf();
$tokenBeforeLogin = $alpha->csrf;
$sessionBeforeLogin = $alpha->sessionId();
$login = $alpha->login('20250001', 'TestPass123!');
check(
    'Login valid mengembalikan user dan role mahasiswa',
    $login['status'] === 200
        && ($login['json']['data']['user']['nim'] ?? '') === '20250001'
        && ($login['json']['data']['user']['role'] ?? '') === 'mahasiswa',
    [
        'status' => $login['status'],
        'nim' => $login['json']['data']['user']['nim'] ?? null,
        'role' => $login['json']['data']['user']['role'] ?? null,
    ]
);
check(
    'Respons login tidak membocorkan password_hash',
    $login['json'] !== null && !str_contains($login['raw'], 'password_hash') && !str_contains($login['raw'], '$2y$'),
    ['raw_len' => strlen($login['raw'])]
);
$sessionAfterLogin = $alpha->sessionId();
check(
    'Session ID diregenerasi saat login (cegah session fixation)',
    is_string($sessionBeforeLogin) && is_string($sessionAfterLogin) && $sessionBeforeLogin !== $sessionAfterLogin,
    [
        'regenerated' => is_string($sessionBeforeLogin) && is_string($sessionAfterLogin) && $sessionBeforeLogin !== $sessionAfterLogin,
        'before_length' => is_string($sessionBeforeLogin) ? strlen($sessionBeforeLogin) : null,
        'after_length' => is_string($sessionAfterLogin) ? strlen($sessionAfterLogin) : null,
    ]
);

$cookie = $alpha->sessionSetCookie();
$cookieHasHttpOnly = is_string($cookie) && stripos($cookie, 'HttpOnly') !== false;
$cookieHasSameSiteLax = is_string($cookie) && stripos($cookie, 'SameSite=Lax') !== false;
$cookiePathScoped = is_string($cookie) && stripos($cookie, 'Path=/campus-event-system-test/') !== false;
check(
    'Cookie sesi memiliki HttpOnly dan SameSite=Lax',
    $cookieHasHttpOnly && $cookieHasSameSiteLax,
    ['httponly' => $cookieHasHttpOnly, 'samesite_lax' => $cookieHasSameSiteLax]
);
check(
    'Cookie sesi dibatasi pada path aplikasi uji',
    $cookiePathScoped,
    ['path_scoped' => $cookiePathScoped]
);
check(
    'Cookie Secure tidak dipaksa pada localhost HTTP',
    is_string($cookie) && stripos($cookie, '; Secure') === false,
    ['cookie_has_secure' => is_string($cookie) && stripos($cookie, '; Secure') !== false]
);
check(
    'HSTS tidak dikirim pada HTTP lokal',
    $alpha->header('Strict-Transport-Security') === null,
    ['hsts' => $alpha->header('Strict-Transport-Security')]
);

$tokenAfterLogin = $alpha->csrf;
$alpha->csrf = $tokenBeforeLogin;
$stale = $alpha->post('/api/auth/logout', [], true); // explicitly replay the pre-login token
$alpha->csrf = $tokenAfterLogin;
check(
    'CSRF token lama tidak berlaku setelah login (rotasi)',
    $stale['status'] === 403 && ($stale['json']['code'] ?? '') === 'CSRF_TOKEN_INVALID',
    ['status' => $stale['status'], 'token_rotated' => $tokenBeforeLogin !== $tokenAfterLogin]
);
$me = $alpha->get('/api/auth/me');
check(
    'Session login tetap aktif setelah percobaan token lama',
    $me['status'] === 200 && ($me['json']['data']['user']['nim'] ?? '') === '20250001',
    ['status' => $me['status']]
);
$logout = $alpha->post('/api/auth/logout', [], true);
check(
    'Logout dengan token baru berhasil',
    $logout['status'] === 200 && ($logout['json']['success'] ?? false) === true,
    ['status' => $logout['status']]
);
$meAfter = $alpha->get('/api/auth/me');
check(
    'Setelah logout /api/auth/me menolak 401',
    $meAfter['status'] === 401,
    ['status' => $meAfter['status']]
);

// ---------------------------------------------------------------------------
// Login brute-force / rate limiting
// ---------------------------------------------------------------------------
$brute = new HttpClient($BASE_URL, $TEMP_DIR, 'brute');
$brute->initCsrf();
$statuses = [];
for ($i = 0; $i < 10; $i++) {
    $response = $brute->post('/api/auth/login', ['identifier' => '20250001', 'password' => 'WrongPass' . $i . '!']);
    $statuses[] = $response['status'];
    if ($response['status'] === 429) {
        break;
    }
}
$rateLimited = in_array(429, $statuses, true);
$retryAfter = $brute->header('Retry-After');
check(
    'Login dibatasi setelah 10 percobaan gagal (rate limit/lockout)',
    $rateLimited,
    ['statuses' => $statuses, 'retry_after' => $retryAfter]
);
if (!$rateLimited) {
    finding(
        'F-01',
        'Endpoint login tidak memiliki rate limiting / lockout',
        'MEDIUM',
        'Controllers/Api/AuthController.php::login (POST /api/auth/login)',
        'Terapkan RateLimiter per IP + identifier dengan respons 429 dan Retry-After; pertimbangkan lockout sementara setelah N kegagalan.'
    );
}
// The brute-force probe above deliberately exhausts the buckets for this IP
// and identifier. Reset them so the functional checks below can log in again;
// the limiter itself was already verified by the check above.
foreach (glob($ratelimitDir . '\\*') ?: [] as $file) {
    if (is_file($file)) {
        @unlink($file);
    }
}

// ---------------------------------------------------------------------------
// Role and access control
// ---------------------------------------------------------------------------
$anonApi = new HttpClient($BASE_URL, $TEMP_DIR, 'anon_api');
$r = $anonApi->get('/api/mahasiswa/events');
check('API Mahasiswa menolak anonim 401', $r['status'] === 401 && ($r['json']['code'] ?? '') === 'UNAUTHENTICATED', ['status' => $r['status']]);
$r = $anonApi->get('/api/panitia/events');
check('API Panitia menolak anonim 401', $r['status'] === 401 && ($r['json']['code'] ?? '') === 'UNAUTHENTICATED', ['status' => $r['status']]);

$alpha->login('20250001', 'TestPass123!');
$r = $alpha->get('/api/panitia/events');
check('Mahasiswa ditolak 403 pada API Panitia', $r['status'] === 403 && ($r['json']['code'] ?? '') === 'FORBIDDEN', ['status' => $r['status']]);

$panitia1 = new HttpClient($BASE_URL, $TEMP_DIR, 'panitia1');
$p1Login = $panitia1->login('panitia@campus.test', 'panitia123');
check(
    'Login Panitia demo berhasil',
    $p1Login['status'] === 200 && ($p1Login['json']['data']['user']['role'] ?? '') === 'panitia',
    ['status' => $p1Login['status']]
);
$r = $panitia1->get('/api/mahasiswa/events');
check('Panitia ditolak 403 pada API Mahasiswa', $r['status'] === 403 && ($r['json']['code'] ?? '') === 'FORBIDDEN', ['status' => $r['status']]);

$r = $alpha->post('/api/panitia/tickets/verify', ['ticket_code' => 'X', 'event_id' => 1]);
check('Mahasiswa ditolak 403 saat verifikasi tiket', $r['status'] === 403, ['status' => $r['status']]);

$webAnon = new HttpClient($BASE_URL, $TEMP_DIR, 'web_anon');
$r = $webAnon->get('/mahasiswa/dashboard');
check(
    'Halaman Mahasiswa mengarahkan anonim ke login',
    $r['status'] === 302 && str_ends_with((string) $webAnon->header('Location'), '/login'),
    ['status' => $r['status'], 'location' => $webAnon->header('Location')]
);
$r = $alpha->get('/panitia/dashboard');
check(
    'Mahasiswa diarahkan dari halaman Panitia ke dashboard Mahasiswa',
    $r['status'] === 302 && str_ends_with((string) $alpha->header('Location'), '/mahasiswa/dashboard'),
    ['status' => $r['status'], 'location' => $alpha->header('Location')]
);
$r = $panitia1->get('/mahasiswa/dashboard');
check(
    'Panitia diarahkan dari halaman Mahasiswa ke dashboard Panitia',
    $r['status'] === 302 && str_ends_with((string) $panitia1->header('Location'), '/panitia/dashboard'),
    ['status' => $r['status'], 'location' => $panitia1->header('Location')]
);

// ---------------------------------------------------------------------------
// Event creation, ticket claim, quota
// ---------------------------------------------------------------------------
$startsAt = date('Y-m-d H:i', time() + 86400 * 30);
$endsAt = date('Y-m-d H:i', time() + 86400 * 31);
$create = $panitia1->post('/api/panitia/events', [
    'name' => 'Phase5 Kuota Test',
    'description' => 'Event uji kuota dan check-in.',
    'location' => 'Gedung Uji',
    'starts_at' => $startsAt,
    'ends_at' => $endsAt,
    'quota' => 2,
]);
$eventId = (int) ($create['json']['data']['event']['id'] ?? 0);
check(
    'Panitia dapat membuat event kuota 2',
    $create['status'] === 201 && $eventId > 0 && (int) ($create['json']['data']['event']['quota'] ?? 0) === 2,
    ['status' => $create['status'], 'event_id' => $eventId]
);
if ($eventId === 0) {
    $eventId = dbCount("SELECT id FROM events WHERE name = 'Phase5 Kuota Test' ORDER BY id DESC LIMIT 1");
}

$beta = new HttpClient($BASE_URL, $TEMP_DIR, 'beta');
$beta->login('20250002', 'TestPass123!');
$gamma = new HttpClient($BASE_URL, $TEMP_DIR, 'gamma');
$gamma->login('20250003', 'TestPass123!');

$r = $alpha->post('/api/mahasiswa/tickets/claim', ['event_id' => $eventId], false);
check(
    'Klaim tiket tanpa CSRF ditolak 403',
    $r['status'] === 403 && ($r['json']['code'] ?? '') === 'CSRF_TOKEN_INVALID',
    ['status' => $r['status']]
);
$claim1 = $alpha->post('/api/mahasiswa/tickets/claim', ['event_id' => $eventId]);
$ticketCode = (string) ($claim1['json']['data']['ticket']['ticket_code'] ?? $claim1['json']['data']['ticket']['code'] ?? '');
check(
    'Mahasiswa 1 berhasil mengklaim tiket',
    $claim1['status'] === 200 && str_starts_with($ticketCode, 'CES-'),
    ['status' => $claim1['status'], 'code_prefix' => substr($ticketCode, 0, 8), 'code_length' => strlen($ticketCode)]
);
$ticketId = (int) ($claim1['json']['data']['ticket']['id'] ?? 0);
$qrResponse = $ticketId > 0 ? $alpha->get('/mahasiswa/tickets/' . $ticketId . '/qr') : ['status' => 0, 'raw' => '', 'content_type' => ''];
$qrIsLocalSvg = $qrResponse['status'] === 200
    && stripos((string) ($qrResponse['content_type'] ?? ''), 'image/svg+xml') !== false
    && str_contains((string) ($qrResponse['raw'] ?? ''), '<svg')
    && !str_contains((string) ($qrResponse['raw'] ?? ''), 'qrserver');
check(
    'QR tiket dibuat lokal sebagai SVG (tanpa layanan pihak ketiga)',
    $qrIsLocalSvg,
    ['status' => $qrResponse['status'], 'content_type' => $qrResponse['content_type'] ?? '']
);
$qrOther = $ticketId > 0 ? $beta->get('/mahasiswa/tickets/' . $ticketId . '/qr') : ['status' => 0];
check(
    'QR tiket milik Mahasiswa lain ditolak 404',
    $ticketId > 0 && $qrOther['status'] === 404,
    ['status' => $qrOther['status']]
);
$r = $alpha->post('/api/mahasiswa/tickets/claim', ['event_id' => $eventId]);
check(
    'Klaim tiket ganda ditolak 409',
    $r['status'] === 409 && ($r['json']['code'] ?? '') === 'TICKET_ALREADY_CLAIMED',
    ['status' => $r['status'], 'code' => $r['json']['code'] ?? '']
);
$claim2 = $beta->post('/api/mahasiswa/tickets/claim', ['event_id' => $eventId]);
check(
    'Mahasiswa 2 berhasil mengklaim tiket terakhir',
    $claim2['status'] === 200
        && str_starts_with(
            (string) ($claim2['json']['data']['ticket']['ticket_code'] ?? $claim2['json']['data']['ticket']['code'] ?? ''),
            'CES-'
        ),
    ['status' => $claim2['status']]
);
$claim3 = $gamma->post('/api/mahasiswa/tickets/claim', ['event_id' => $eventId]);
check(
    'Klaim saat kuota habis ditolak 409 QUOTA_EXHAUSTED',
    $claim3['status'] === 409 && ($claim3['json']['code'] ?? '') === 'QUOTA_EXHAUSTED',
    ['status' => $claim3['status'], 'code' => $claim3['json']['code'] ?? '']
);
$eventRow = dbFetch('SELECT quota, tickets_issued FROM events WHERE id = ?', [$eventId]);
check(
    'Counter tickets_issued konsisten dengan kuota (2/2)',
    (int) ($eventRow['tickets_issued'] ?? -1) === 2
        && dbCount('SELECT COUNT(*) FROM tickets WHERE event_id = ?', [$eventId]) === 2,
    ['quota' => (int) ($eventRow['quota'] ?? -1), 'issued' => (int) ($eventRow['tickets_issued'] ?? -1)]
);
$r = $alpha->post('/api/mahasiswa/tickets/claim', ['event_id' => 999999]);
check('Klaim event tidak ada ditolak 404', $r['status'] === 404 && ($r['json']['code'] ?? '') === 'EVENT_NOT_FOUND', ['status' => $r['status']]);
$r = $alpha->post('/api/mahasiswa/tickets/claim', ['event_id' => '1 OR 1=1']);
check('Klaim dengan event_id tidak valid ditolak 422', $r['status'] === 422, ['status' => $r['status']]);
$r = $panitia1->post('/api/mahasiswa/tickets/claim', ['event_id' => $eventId]);
check('Panitia tidak dapat mengklaim tiket Mahasiswa (403)', $r['status'] === 403, ['status' => $r['status']]);

// ---------------------------------------------------------------------------
// QR verification / check-in
// ---------------------------------------------------------------------------
$panitia2 = new HttpClient($BASE_URL, $TEMP_DIR, 'panitia2');
$p2Login = $panitia2->login('panitia2@test.local', 'PanitiaPass123!');
check(
    'Panitia kedua dapat login',
    $p2Login['status'] === 200 && ($p2Login['json']['data']['user']['role'] ?? '') === 'panitia',
    ['status' => $p2Login['status']]
);

$r = $panitia1->post('/api/panitia/tickets/verify', ['ticket_code' => $ticketCode, 'event_id' => $eventId], false);
check(
    'Verifikasi tiket tanpa CSRF ditolak 403',
    $r['status'] === 403 && ($r['json']['code'] ?? '') === 'CSRF_TOKEN_INVALID',
    ['status' => $r['status']]
);
$verify = $panitia1->post('/api/panitia/tickets/verify', ['ticket_code' => $ticketCode, 'event_id' => $eventId]);
check(
    'Panitia pemilik event dapat memverifikasi tiket',
    $verify['status'] === 200 && ($verify['json']['data']['result']['ok'] ?? false) === true,
    ['status' => $verify['status'], 'code' => $verify['json']['code'] ?? '']
);
$checkIn = $panitia1->post('/api/panitia/tickets/check-in', ['ticket_code' => $ticketCode, 'event_id' => $eventId]);
check(
    'Check-in tiket valid berhasil',
    $checkIn['status'] === 200 && (($checkIn['json']['data']['result']['ticket']['status'] ?? '') === 'checked_in'),
    ['status' => $checkIn['status'], 'ticket_status' => $checkIn['json']['data']['result']['ticket']['status'] ?? null]
);
$again = $panitia1->post('/api/panitia/tickets/check-in', ['ticket_code' => $ticketCode, 'event_id' => $eventId]);
check(
    'Check-in ganda ditolak 409 ALREADY_CHECKED_IN',
    $again['status'] === 409 && (($again['json']['code'] ?? '') === 'ALREADY_CHECKED_IN'),
    ['status' => $again['status'], 'code' => $again['json']['code'] ?? '']
);
$ticketRow = dbFetch('SELECT status, checked_in_at FROM tickets WHERE ticket_code = ?', [$ticketCode]);
check(
    'Database menandai tiket checked_in dengan waktu check-in',
    ($ticketRow['status'] ?? '') === 'checked_in' && ($ticketRow['checked_in_at'] ?? null) !== null,
    ['row' => $ticketRow]
);
$r = $panitia1->post('/api/panitia/tickets/verify', ['ticket_code' => $ticketCode, 'event_id' => 1]);
check(
    'Verifikasi tiket pada event yang salah ditolak 409 WRONG_EVENT',
    $r['status'] === 409 && ($r['json']['code'] ?? '') === 'WRONG_EVENT',
    ['status' => $r['status'], 'code' => $r['json']['code'] ?? '']
);
$r = $panitia2->post('/api/panitia/tickets/verify', ['ticket_code' => $ticketCode, 'event_id' => $eventId]);
check(
    'Panitia lain tidak dapat memverifikasi tiket event bukan miliknya (404)',
    $r['status'] === 404 && ($r['json']['code'] ?? '') === 'EVENT_NOT_FOUND',
    ['status' => $r['status'], 'code' => $r['json']['code'] ?? '']
);
$r = $panitia2->post('/api/panitia/tickets/check-in', ['ticket_code' => $ticketCode, 'event_id' => $eventId]);
check(
    'Panitia lain tidak dapat check-in event bukan miliknya (404)',
    $r['status'] === 404 && ($r['json']['code'] ?? '') === 'EVENT_NOT_FOUND',
    ['status' => $r['status'], 'code' => $r['json']['code'] ?? '']
);
$r = $gamma->post('/api/panitia/tickets/check-in', ['ticket_code' => $ticketCode, 'event_id' => $eventId]);
check('Mahasiswa tidak dapat melakukan check-in (403)', $r['status'] === 403, ['status' => $r['status']]);
$r = $panitia1->post('/api/panitia/tickets/verify', ['ticket_code' => "' OR '1'='1", 'event_id' => $eventId]);
check(
    'Kode tiket dengan injeksi SQL ditolak sebagai tidak ditemukan (404)',
    $r['status'] === 404 && ($r['json']['code'] ?? '') === 'NOT_FOUND',
    ['status' => $r['status'], 'code' => $r['json']['code'] ?? '']
);

// ---------------------------------------------------------------------------
// Stored XSS
// ---------------------------------------------------------------------------
$xssName = 'XSS Phase5 <script>window.xssp5=1</script>';
$xssLocation = '"><img src=x onerror=window.xssp5=2>';
$xssCreate = $panitia1->post('/api/panitia/events', [
    'name' => $xssName,
    'description' => 'Payload XSS tersimpan.',
    'location' => $xssLocation,
    'starts_at' => date('Y-m-d H:i', time() + 86400 * 40),
    'ends_at' => date('Y-m-d H:i', time() + 86400 * 41),
    'quota' => 5,
]);
$xssEventId = (int) ($xssCreate['json']['data']['event']['id'] ?? 0);
check('Event dengan payload XSS dapat dibuat (setup)', $xssCreate['status'] === 201 && $xssEventId > 0, ['status' => $xssCreate['status']]);

$eventsPage = $alpha->get('/mahasiswa/events');
$eventsHtml = (string) $eventsPage['raw'];
check(
    'Halaman daftar event meng-escape payload script',
    $eventsPage['status'] === 200
        && str_contains($eventsHtml, '&lt;script&gt;window.xssp5')
        && !str_contains($eventsHtml, '<script>window.xssp5')
        && !str_contains($eventsHtml, '<img src=x onerror=window.xssp5'),
    ['status' => $eventsPage['status'], 'escaped' => str_contains($eventsHtml, '&lt;script&gt;window.xssp5')]
);
$homePage = $webAnon->get('/');
check(
    'Halaman beranda tidak memuat payload XSS mentah',
    $homePage['status'] === 200
        && !str_contains((string) $homePage['raw'], '<script>window.xssp5')
        && !str_contains((string) $homePage['raw'], '<img src=x onerror=window.xssp5'),
    ['status' => $homePage['status']]
);
$panitiaPage = $panitia1->get('/panitia/events');
check(
    'Halaman panitia tidak memuat payload XSS mentah',
    $panitiaPage['status'] === 200
        && !str_contains((string) $panitiaPage['raw'], '<script>window.xssp5')
        && !str_contains((string) $panitiaPage['raw'], '<img src=x onerror=window.xssp5'),
    ['status' => $panitiaPage['status']]
);
$apiEvents = $alpha->get('/api/mahasiswa/events');
check(
    'API event mengembalikan JSON (bukan HTML) untuk payload XSS',
    $apiEvents['status'] === 200 && str_contains((string) $apiEvents['content_type'], 'application/json'),
    ['status' => $apiEvents['status'], 'content_type' => $apiEvents['content_type']]
);

// ---------------------------------------------------------------------------
// SQL injection on login / lookup / path parameter
// ---------------------------------------------------------------------------
$sqli = new HttpClient($BASE_URL, $TEMP_DIR, 'sqli');
$sqli->initCsrf();
$r = $sqli->post('/api/auth/login', ['identifier' => "' OR '1'='1", 'password' => 'anything']);
check(
    'Login dengan payload SQL injection ditolak 401 (tanpa bypass)',
    $r['status'] === 401 && ($r['json']['code'] ?? '') === 'INVALID_CREDENTIALS',
    ['status' => $r['status'], 'code' => $r['json']['code'] ?? '']
);
$r = $sqli->post('/api/auth/login', ['identifier' => "admin@x.com' OR '1'='1' -- ", 'password' => 'x']);
check('Login dengan injeksi email tetap 401', $r['status'] === 401, ['status' => $r['status']]);
$r = $sqli->post('/api/auth/registration/lookup', ['nim' => "' OR '1'='1"]);
check(
    'Lookup NIM dengan injeksi SQL ditolak generik tanpa data mahasiswa',
    in_array($r['status'], [404, 422], true)
        && !isset($r['json']['data']['student'])
        && !str_contains($r['raw'], 'campus.test'),
    ['status' => $r['status'], 'code' => $r['json']['code'] ?? '']
);
$r = $alpha->get('/api/mahasiswa/events/1%20OR%201=1');
check('ID event dengan injeksi path ditolak (400/404)', in_array($r['status'], [400, 404], true), ['status' => $r['status']]);

// ---------------------------------------------------------------------------
// Sensitive file exposure and VCS hygiene
// ---------------------------------------------------------------------------
$gitignore = is_file($MAIN_APP_DIR . '\\.gitignore') ? (string) file_get_contents($MAIN_APP_DIR . '\\.gitignore') : '';
$envIgnored = preg_match('/^\.env$/m', $gitignore) === 1 || preg_match('/^\.env\.\*$/m', $gitignore) === 1;
check(
    '.env diabaikan Git dan .env.example tetap disediakan sebagai contoh',
    $envIgnored
        && str_contains($gitignore, '!.env.example')
        && is_file($MAIN_APP_DIR . '\\.env.example'),
    ['env_ignored' => $envIgnored]
);
$probes = [
    '/Storage/backups/campus_event_system_before_phase1_20261212_160256.sql' => 404,
    '/Storage/logs/app.log' => 404,
    '/Config/database.php' => 404,
    '/.env' => 403,
    '/.env.example' => 403,
];
$probeResults = [];
foreach ($probes as $path => $expected) {
    $probeResults[$path] = webStatus($MAIN_URL . $path);
}
$allProbesOk = true;
foreach ($probes as $path => $expected) {
    if ($probeResults[$path] !== $expected) {
        $allProbesOk = false;
    }
}
check(
    'File sensitif tidak dapat diakses langsung via web (log/backup/config/.env)',
    $allProbesOk,
    $probeResults
);

$ignoresBackups = str_contains($gitignore, 'Storage/backups');
check(
    '.gitignore mengabaikan Storage/backups (dump SQL berisi data)',
    $ignoresBackups,
    ['has_storage_backups_rule' => $ignoresBackups]
);
if (!$ignoresBackups) {
    finding(
        'F-02',
        'Dump database berisi data pribadi tidak diabaikan Git',
        'HIGH',
        '.gitignore; Storage/backups/campus_event_system_before_phase1_20261212_160256.sql',
        'Tambahkan Storage/backups/* (kecuali .gitkeep) ke .gitignore dan jangan pernah commit file dump.'
    );
}

// ---------------------------------------------------------------------------
// Configuration hardening (F-03, F-04, F-05, F-06, F-07)
// ---------------------------------------------------------------------------
$appConfigSource = is_file($MAIN_APP_DIR . '\\Config\\app.php')
    ? (string) file_get_contents($MAIN_APP_DIR . '\\Config\\app.php')
    : '';
$dbConfigSource = is_file($MAIN_APP_DIR . '\\Config\\database.php')
    ? (string) file_get_contents($MAIN_APP_DIR . '\\Config\\database.php')
    : '';
$authConfigSource = is_file($MAIN_APP_DIR . '\\Config\\auth.php')
    ? (string) file_get_contents($MAIN_APP_DIR . '\\Config\\auth.php')
    : '';

check(
    'Debug dibaca dari environment dan tidak hardcoded true',
    str_contains($appConfigSource, "Env::bool('APP_DEBUG'")
        && preg_match("/'debug'\\s*=>\\s*true/", $appConfigSource) !== 1
);
check(
    'Kredensial database dibaca dari environment',
    str_contains($dbConfigSource, "Env::get('DB_USERNAME'")
        && str_contains($dbConfigSource, "Env::get('DB_PASSWORD'")
        && preg_match("/'username'\\s*=>\\s*'root'/", $dbConfigSource) !== 1
);
check(
    'Cookie Secure dan HSTS dapat dikonfigurasi per environment',
    str_contains($authConfigSource, "Env::bool('SESSION_SECURE'")
        && str_contains($appConfigSource, "Env::bool('APP_HSTS'")
);
check(
    'Halaman tiket memakai QR lokal, bukan layanan eksternal',
    !str_contains(
        (string) file_get_contents($MAIN_APP_DIR . '\\Views\\pages\\mahasiswa\\tickets.php'),
        'api.qrserver.com'
    )
);
$legacy = new HttpClient($BASE_URL, $TEMP_DIR, 'legacy');
$legacy->initCsrf();
$legacyActivation = $legacy->post('/api/auth/activation', [
    'nim' => '20240001',
    'activation_code' => 'DEMO-MHS-2024-0001',
]);
$legacyRegister = $legacy->post('/api/auth/register', [
    'nim' => '20240001',
    'activation_code' => 'DEMO-MHS-2024-0001',
    'password' => 'Legacy123!',
    'password_confirmation' => 'Legacy123!',
]);
check(
    'Endpoint registrasi legacy dinonaktifkan (410)',
    $legacyActivation['status'] === 410
        && ($legacyActivation['json']['code'] ?? '') === 'LEGACY_REGISTRATION_DISABLED'
        && $legacyRegister['status'] === 410
        && ($legacyRegister['json']['code'] ?? '') === 'LEGACY_REGISTRATION_DISABLED',
    [
        'activation_status' => $legacyActivation['status'],
        'register_status' => $legacyRegister['status'],
    ]
);

// ---------------------------------------------------------------------------
// Main database must remain untouched
// ---------------------------------------------------------------------------
$mainAfter = snapshotCounts($mainPdo, 'campus_event_system');
check(
    'Database utama tidak berubah selama audit',
    $mainBefore === $mainAfter,
    ['before' => $mainBefore, 'after' => $mainAfter]
);

// ---------------------------------------------------------------------------
// Cleanup test artifacts (isolated DB only)
// ---------------------------------------------------------------------------
dbExec("DELETE t FROM tickets t INNER JOIN events e ON e.id = t.event_id WHERE e.name LIKE 'Phase5 %' OR e.name LIKE 'XSS Phase5%'");
dbExec("DELETE FROM events WHERE name LIKE 'Phase5 %' OR name LIKE 'XSS Phase5%'");
foreach (glob($sessionsDir . '\\sess_*') ?: [] as $file) {
    @unlink($file);
}
foreach (glob($ratelimitDir . '\\*') ?: [] as $file) {
    if (is_file($file)) {
        @unlink($file);
    }
}
foreach (glob($TEMP_DIR . '\\cookies_*.txt') ?: [] as $file) {
    @unlink($file);
}

// ---------------------------------------------------------------------------
// Report
// ---------------------------------------------------------------------------
$total = count($results);
$passed = count(array_filter($results, static fn (array $r): bool => $r['pass']));
$failed = $total - $passed;

if ($findings === []) {
    $findings[] = [
        'id' => 'F-00',
        'title' => 'Tidak ada temuan pada cakupan otomatis',
        'risk' => 'INFO',
        'location' => '-',
        'recommendation' => '-',
    ];
}

$payload = [
    'timestamp' => gmdate('c'),
    'base_url' => $BASE_URL,
    'database' => 'campus_event_system_test',
    'total' => $total,
    'passed' => $passed,
    'failed' => $failed,
    'verdict' => $failed === 0 ? 'LULUS' : 'PERLU PERBAIKAN',
    'checks' => $results,
    'findings' => $findings,
];
file_put_contents($RESULT_FILE, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL);

$output = ob_get_clean();
file_put_contents(__DIR__ . '/run-tests-output.txt', $output . PHP_EOL . "TOTAL {$total} | PASS {$passed} | FAIL {$failed} | VERDICT " . $payload['verdict'] . PHP_EOL);

echo PHP_EOL . "TOTAL {$total} | PASS {$passed} | FAIL {$failed} | VERDICT " . $payload['verdict'] . PHP_EOL;
