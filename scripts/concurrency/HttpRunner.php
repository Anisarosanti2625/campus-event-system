<?php

declare(strict_types=1);

namespace CampusEvent\Concurrency;

use RuntimeException;

/**
 * Real HTTP client for login, claims, probes, and website verification.
 *
 * Claims are sent with curl_multi so all different student sessions hit the
 * real backend at the same time. Cookies/CSRF values stay in memory only.
 */
final class HttpRunner
{
    private string $baseUrl;
    private string $cookieName;
    private int $timeout;

    /** @var \Closure|null */
    private ?\Closure $logger;

    /** @var array<string, true> */
    private array $knownSessionIds = [];

    public function __construct(
        string $baseUrl,
        string $cookieName = 'campus_event_session',
        int $timeout = 60,
        ?\Closure $logger = null
    ) {
        $baseUrl = rtrim(trim($baseUrl), '/');

        if (preg_match('#^https?://#i', $baseUrl) !== 1) {
            throw new RuntimeException('URL aplikasi tidak valid: ' . $baseUrl);
        }

        $this->baseUrl = $baseUrl;
        $this->cookieName = $cookieName;
        $this->timeout = max(5, $timeout);
        $this->logger = $logger;
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * @return array<int, string>
     */
    public function knownSessionIds(): array
    {
        return array_keys($this->knownSessionIds);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function request(string $method, string $path, array $options = []): HttpResponse
    {
        $handle = $this->createHandle($method, $path, $options);
        $started = microtime(true);
        $raw = curl_exec($handle);
        $elapsed = (microtime(true) - $started) * 1000;
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($handle);
        $error = curl_error($handle);
        curl_close($handle);

        $response = $this->parseResponse(
            is_string($raw) ? $raw : '',
            $status,
            $errno,
            $error,
            $elapsed
        );
        $this->rememberSession($response);

        return $response;
    }

    /**
     * Performs the real CSRF + login + /me sequence for one account.
     *
     * @param array{role:string,identifier:string,password:string,user_id?:int} $account
     * @return array<string, mixed>
     */
    public function login(array $account): array
    {
        $started = microtime(true);
        $role = (string) ($account['role'] ?? '');
        $identifier = (string) ($account['identifier'] ?? '');
        $password = (string) ($account['password'] ?? '');

        if (!in_array($role, ['mahasiswa', 'panitia'], true) || $identifier === '' || $password === '') {
            throw new RuntimeException('Data akun login tidak lengkap.');
        }

        $csrf = $this->request('GET', '/api/auth/csrf', ['accept' => 'application/json']);

        if ($csrf->status !== 200 || !$csrf->success()) {
            throw new RuntimeException(sprintf(
                'Penyiapan CSRF gagal untuk %s (HTTP %d%s).',
                $identifier,
                $csrf->status,
                $csrf->code() !== '' ? ', ' . $csrf->code() : ''
            ));
        }

        $preCookie = $csrf->cookie($this->cookieName);
        $preToken = $csrf->data()['csrf_token'] ?? '';

        if (!is_string($preCookie) || $preCookie === '' || !is_string($preToken) || $preToken === '') {
            throw new RuntimeException('Cookie/CSRF awal tidak diterima untuk ' . $identifier . '.');
        }

        $login = $this->request('POST', '/api/auth/login', [
            'accept' => 'application/json',
            'cookie' => $preCookie,
            'csrf' => $preToken,
            'json' => [
                'identifier' => $identifier,
                'password' => $password,
            ],
        ]);

        if ($login->status !== 200 || !$login->success()) {
            $message = is_string($login->json['message'] ?? null) ? (string) $login->json['message'] : '';
            throw new RuntimeException(sprintf(
                'Login gagal untuk %s (HTTP %d%s%s).',
                $identifier,
                $login->status,
                $login->code() !== '' ? ', ' . $login->code() : '',
                $message !== '' ? ': ' . $message : ''
            ));
        }

        $loginCookie = $login->cookie($this->cookieName);
        $cookie = $loginCookie ?? $preCookie;
        $token = $login->data()['csrf_token'] ?? $preToken;

        if (!is_string($token) || $token === '') {
            throw new RuntimeException('CSRF token hasil login tidak diterima untuk ' . $identifier . '.');
        }

        $me = $this->request('GET', '/api/auth/me', [
            'accept' => 'application/json',
            'cookie' => $cookie,
            'csrf' => $token,
        ]);

        if ($me->status !== 200 || !$me->success()) {
            throw new RuntimeException(sprintf(
                'Sesi login tidak valid untuk %s (HTTP %d%s).',
                $identifier,
                $me->status,
                $me->code() !== '' ? ', ' . $me->code() : ''
            ));
        }

        $meData = $me->data();
        $user = is_array($meData['user'] ?? null) ? $meData['user'] : [];
        $meToken = $meData['csrf_token'] ?? $token;

        if (!is_string($meToken) || $meToken === '') {
            $meToken = $token;
        }

        if (($user['role'] ?? '') !== $role) {
            throw new RuntimeException(sprintf(
                'Role sesi tidak cocok untuk %s (harap %s, dapat %s).',
                $identifier,
                $role,
                (string) ($user['role'] ?? '')
            ));
        }

        if (isset($account['user_id']) && (int) ($user['id'] ?? 0) !== (int) $account['user_id']) {
            throw new RuntimeException('ID user sesi tidak cocok untuk ' . $identifier . '.');
        }

        if ($role === 'mahasiswa' && (string) ($user['nim'] ?? '') !== $identifier) {
            throw new RuntimeException('NIM sesi tidak cocok untuk ' . $identifier . '.');
        }

        if ($role === 'panitia' && strcasecmp((string) ($user['email'] ?? ''), $identifier) !== 0) {
            throw new RuntimeException('Email sesi tidak cocok untuk ' . $identifier . '.');
        }

        return [
            'role' => $role,
            'identifier' => $identifier,
            'user_id' => (int) ($user['id'] ?? 0),
            'name' => (string) ($user['name'] ?? ''),
            'nim' => (string) ($user['nim'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'cookie' => $cookie,
            'csrf' => $meToken,
            'login_wall_ms' => round((microtime(true) - $started) * 1000, 2),
            'had_set_cookie' => $loginCookie !== null,
            'cookie_rotated' => $loginCookie !== null && $loginCookie !== $preCookie,
        ];
    }

    /**
     * @param array<string, mixed> $state
     */
    public function logout(array $state): bool
    {
        $cookie = $state['cookie'] ?? null;
        $csrf = $state['csrf'] ?? null;

        if (!is_string($cookie) || $cookie === '' || !is_string($csrf) || $csrf === '') {
            return false;
        }

        $response = $this->request('POST', '/api/auth/logout', [
            'accept' => 'application/json',
            'cookie' => $cookie,
            'csrf' => $csrf,
        ]);

        return $response->status === 200;
    }

    /**
     * Fires one claim per state. By default every request is in flight at once.
     *
     * @param array<int, array<string, mixed>> $states
     * @return array{requests:array<int,array<string,mixed>>,max_in_flight:int,wall_time_ms:float,batches:int,concurrency:int}
     */
    public function claimConcurrent(array $states, int $eventId, ?int $concurrency = null): array
    {
        $total = count($states);

        if ($total === 0) {
            return [
                'requests' => [],
                'max_in_flight' => 0,
                'wall_time_ms' => 0.0,
                'batches' => 0,
                'concurrency' => 0,
            ];
        }

        $concurrency = $concurrency === null ? $total : (int) $concurrency;
        $concurrency = max(1, min($concurrency, $total));
        $results = [];
        $maxInFlight = 0;
        $batches = 0;
        $wallStart = microtime(true);

        for ($offset = 0; $offset < $total; $offset += $concurrency) {
            $batch = array_slice($states, $offset, $concurrency, true);
            $batches++;
            $multi = curl_multi_init();

            /** @var array<int, array{handle:\CurlHandle, meta:array<string,mixed>, started:float}> $pending */
            $pending = [];

            foreach ($batch as $index => $state) {
                $handle = $this->createHandle('POST', '/api/mahasiswa/tickets/claim', [
                    'accept' => 'application/json',
                    'cookie' => (string) ($state['cookie'] ?? ''),
                    'csrf' => (string) ($state['csrf'] ?? ''),
                    'json' => ['event_id' => $eventId],
                    'timeout' => max($this->timeout, 120),
                ]);

                $id = spl_object_id($handle);
                $pending[$id] = [
                    'handle' => $handle,
                    'started' => microtime(true),
                    'meta' => [
                        'index' => (int) $index,
                        'state' => $state,
                    ],
                ];

                curl_multi_add_handle($multi, $handle);
            }

            $running = 0;

            do {
                $status = curl_multi_exec($multi, $running);
                $maxInFlight = max($maxInFlight, $running);

                if ($running > 0) {
                    $selected = curl_multi_select($multi, 0.2);

                    if ($selected === -1) {
                        usleep(1000);
                    }
                }

                if ($status !== CURLM_OK && $running > 0) {
                    break;
                }
            } while ($running > 0);

            while (($info = curl_multi_info_read($multi)) !== false) {
                $handle = $info['handle'];

                if (!$handle instanceof \CurlHandle) {
                    continue;
                }

                $id = spl_object_id($handle);
                $entry = $pending[$id] ?? null;

                if ($entry === null) {
                    continue;
                }

                $elapsed = (microtime(true) - $entry['started']) * 1000;
                $content = curl_multi_getcontent($handle);
                $httpStatus = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
                $errno = curl_errno($handle);
                $error = curl_error($handle);
                $response = $this->parseResponse(
                    is_string($content) ? $content : '',
                    $httpStatus,
                    $errno,
                    $error,
                    $elapsed
                );
                $this->rememberSession($response);

                $state = $entry['meta']['state'];
                $data = $response->data();
                $ticket = is_array($data['ticket'] ?? null) ? $data['ticket'] : [];

                $results[] = [
                    'index' => (int) $entry['meta']['index'] + 1,
                    'state_index' => (int) $entry['meta']['index'],
                    'user_id' => (int) ($state['user_id'] ?? 0),
                    'nim' => (string) ($state['identifier'] ?? ''),
                    'status' => $response->status,
                    'code' => $response->code(),
                    'success' => $response->success(),
                    'latency_ms' => round($elapsed, 2),
                    'ticket_id' => (int) ($ticket['id'] ?? 0),
                    'ticket_code' => (string) ($ticket['ticket_code'] ?? ''),
                    'body_ok' => $response->isJson(),
                    'error' => $response->error,
                ];

                curl_multi_remove_handle($multi, $handle);
                curl_close($handle);
                unset($pending[$id]);
            }

            // Handles left behind by an abnormal multi error are reported as network failures.
            foreach ($pending as $entry) {
                $results[] = [
                    'index' => (int) $entry['meta']['index'] + 1,
                    'state_index' => (int) $entry['meta']['index'],
                    'user_id' => (int) ($entry['meta']['state']['user_id'] ?? 0),
                    'nim' => (string) ($entry['meta']['state']['identifier'] ?? ''),
                    'status' => 0,
                    'code' => 'NETWORK_ERROR',
                    'success' => false,
                    'latency_ms' => round((microtime(true) - $entry['started']) * 1000, 2),
                    'ticket_id' => 0,
                    'ticket_code' => '',
                    'body_ok' => false,
                    'error' => 'curl_multi tidak menyelesaikan request.',
                ];

                curl_multi_remove_handle($multi, $entry['handle']);
                curl_close($entry['handle']);
            }

            curl_multi_close($multi);
        }

        usort($results, static fn (array $left, array $right): int => $left['index'] <=> $right['index']);

        return [
            'requests' => $results,
            'max_in_flight' => $maxInFlight,
            'wall_time_ms' => round((microtime(true) - $wallStart) * 1000, 2),
            'batches' => $batches,
            'concurrency' => $concurrency,
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    private function createHandle(string $method, string $path, array $options): \CurlHandle
    {
        $url = preg_match('#^https?://#i', $path) === 1
            ? $path
            : $this->baseUrl . '/' . ltrim($path, '/');

        $headers = [
            'Accept: ' . (string) ($options['accept'] ?? 'application/json'),
            'User-Agent: CampusEvent-ConcurrencyCLI/1.0',
        ];
        $body = null;

        if (array_key_exists('json', $options)) {
            $encoded = json_encode($options['json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if (!is_string($encoded)) {
                throw new RuntimeException('Payload JSON tidak dapat dibuat.');
            }

            $body = $encoded;
            $headers[] = 'Content-Type: application/json';
        } elseif (array_key_exists('form', $options)) {
            $body = http_build_query((array) $options['form']);
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        } elseif (array_key_exists('body', $options)) {
            $body = (string) $options['body'];
        }

        $csrf = $options['csrf'] ?? null;

        if (is_string($csrf) && $csrf !== '') {
            $headers[] = 'X-CSRF-Token: ' . $csrf;
        }

        foreach ((array) ($options['headers'] ?? []) as $header) {
            if (is_string($header) && $header !== '') {
                $headers[] = $header;
            }
        }

        $handle = curl_init($url);

        if (!$handle instanceof \CurlHandle) {
            throw new RuntimeException('cURL handle tidak dapat dibuat.');
        }

        $curlOptions = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => (int) ($options['timeout'] ?? $this->timeout),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'CampusEvent-ConcurrencyCLI/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        ];

        $cookie = $options['cookie'] ?? null;

        if (is_string($cookie) && $cookie !== '') {
            $curlOptions[CURLOPT_COOKIE] = $cookie;
        }

        if ($body !== null) {
            $curlOptions[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($handle, $curlOptions);

        return $handle;
    }

    private function parseResponse(
        string $raw,
        int $status,
        int $errno,
        string $error,
        float $elapsedMs
    ): HttpResponse {
        $headerText = '';
        $body = $raw;

        $separator = strpos($raw, "\r\n\r\n");

        if ($separator === false) {
            $separator = strpos($raw, "\n\n");
        }

        if ($separator !== false) {
            $headerLength = $raw[$separator] === "\r" ? 4 : 2;
            $headerText = substr($raw, 0, $separator);
            $body = substr($raw, $separator + $headerLength);
        }

        $headers = [];
        $cookies = [];

        foreach (preg_split('/\r\n|\n|\r/', $headerText) ?: [] as $line) {
            $colon = strpos($line, ':');

            if ($colon === false) {
                continue;
            }

            $name = strtolower(trim(substr($line, 0, $colon)));
            $value = trim(substr($line, $colon + 1));

            if ($name === '' || $value === '') {
                continue;
            }

            $headers[$name][] = $value;

            if ($name === 'set-cookie') {
                $cookies[] = $value;
            }
        }

        $json = null;
        $trimmed = ltrim($body);

        if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
            $decoded = json_decode($body, true);

            if (is_array($decoded)) {
                $json = $decoded;
            }
        }

        if ($errno !== 0 && $error === '') {
            $error = 'cURL error ' . $errno;
        }

        return new HttpResponse($status, $body, $headers, $cookies, $json, $error, $elapsedMs);
    }

    private function rememberSession(HttpResponse $response): void
    {
        $cookie = $response->cookie($this->cookieName);

        if ($cookie === null) {
            return;
        }

        $separator = strpos($cookie, '=');

        if ($separator === false) {
            return;
        }

        $value = substr($cookie, $separator + 1);

        if (preg_match('/^[A-Za-z0-9,-]+$/', $value) === 1) {
            $this->knownSessionIds[$value] = true;
        }
    }
}
