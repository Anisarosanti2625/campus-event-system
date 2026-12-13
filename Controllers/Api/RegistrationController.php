<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\Controller;
use App\Core\Mailer;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Models\RegistrationOtp;
use App\Models\Student;
use App\Models\User;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * REST API for NIM-based registration with email OTP.
 *
 * The client only sends NIM, password, and OTP. Name and email are always
 * loaded from the server-side students table.
 */
final class RegistrationController extends Controller
{
    /** @var array<string, mixed> */
    private const DEFAULTS = [
        'otp' => [
            'length' => 6,
            'ttl_seconds' => 600,
            'max_attempts' => 5,
            'resend_cooldown_seconds' => 60,
            'max_sends_per_hour' => 5,
            'send_window_seconds' => 3600,
        ],
        'rate_limit' => [
            'lookup' => ['max_attempts' => 20, 'window_seconds' => 300],
            'request_otp' => ['max_attempts' => 5, 'window_seconds' => 3600],
            'resend_otp' => ['max_attempts' => 5, 'window_seconds' => 3600],
            'verify' => ['max_attempts' => 15, 'window_seconds' => 900],
        ],
        'session_verify_key' => 'registration_verify_tokens',
    ];

    /** @var array<string, mixed> */
    private array $config;

    public function __construct()
    {
        /** @var array<string, mixed> $authConfig */
        $authConfig = require dirname(__DIR__, 2) . '/Config/auth.php';
        $registration = is_array($authConfig['registration'] ?? null)
            ? $authConfig['registration']
            : [];

        /** @var array<string, mixed> $config */
        $config = array_replace_recursive(self::DEFAULTS, $registration);
        $this->config = $config;
    }

    /**
     * Looks up an active student by NIM. Rejects unknown/inactive NIMs and
     * NIMs whose account (or email) already exists.
     */
    public function lookup(Request $request): Response
    {
        $nim = $this->trimmedString($request, 'nim');

        $validator = new Validator(['nim' => $nim]);
        $validator
            ->required('nim', 'NIM')
            ->string('nim', 'NIM')
            ->max('nim', 20, 'NIM');

        if ($validator->fails()) {
            return $this->fail('Data pencarian tidak valid.', 422, $validator->errors(), 'VALIDATION_ERROR');
        }

        $limited = $this->rateLimited($request, 'lookup');

        if ($limited !== null) {
            return $limited;
        }

        $student = (new Student())->findActiveByNim($nim);

        if ($student === null) {
            return $this->studentNotFound();
        }

        if ($this->accountExists($nim, (string) $student['email'])) {
            return $this->accountExistsResponse();
        }

        return $this->success([
            'student' => [
                'nim' => (string) $student['nim'],
                'name' => (string) $student['name'],
                'email_masked' => $this->maskEmail((string) $student['email']),
            ],
        ], 'NIM ditemukan. Silakan buat password untuk melanjutkan.');
    }

    /**
     * Creates a pending registration and sends the first OTP.
     */
    public function requestOtp(Request $request): Response
    {
        $nim = $this->trimmedString($request, 'nim');
        $password = $this->rawString($request, 'password');
        $passwordConfirmation = $this->rawString($request, 'password_confirmation');

        $validator = new Validator([
            'nim' => $nim,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ]);
        $validator
            ->required('nim', 'NIM')
            ->string('nim', 'NIM')
            ->max('nim', 20, 'NIM')
            ->required('password', 'Password')
            ->string('password', 'Password')
            ->min('password', 8, 'Password')
            ->max('password', 72, 'Password')
            ->required('password_confirmation', 'Konfirmasi password')
            ->string('password_confirmation', 'Konfirmasi password');

        $errors = $validator->errors();

        if ($password !== '' && strlen($password) > 72) {
            $errors['password'] = 'Password maksimal 72 byte.';
        }

        if ($password !== $passwordConfirmation && !isset($errors['password_confirmation'])) {
            $errors['password_confirmation'] = 'Konfirmasi password tidak cocok.';
        }

        if ($errors !== []) {
            return $this->fail('Data registrasi tidak valid.', 422, $errors, 'VALIDATION_ERROR');
        }

        $limited = $this->rateLimited($request, 'request_otp', $nim);

        if ($limited !== null) {
            return $limited;
        }

        $student = (new Student())->findActiveByNim($nim);

        if ($student === null) {
            return $this->studentNotFound();
        }

        $email = (string) $student['email'];

        if ($this->accountExists($nim, $email)) {
            return $this->accountExistsResponse();
        }

        $otp = $this->generateOtp();
        $verifyToken = bin2hex(random_bytes(32));
        $settings = $this->otpSettings();

        try {
            $result = (new RegistrationOtp())->start(
                $nim,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                password_hash($otp, PASSWORD_DEFAULT),
                password_hash($verifyToken, PASSWORD_DEFAULT),
                (int) $settings['max_attempts'],
                (int) $settings['ttl_seconds'],
                (int) $settings['resend_cooldown_seconds'],
                (int) $settings['max_sends_per_hour'],
                (int) $settings['send_window_seconds'],
                $request->ip(),
                $this->deliveryCallback($student, $otp, (int) $settings['ttl_seconds'])
            );
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                return $this->conflictResponse();
            }

            throw $exception;
        } catch (RuntimeException $exception) {
            return $this->emailFailureResponse();
        }

        if ($result['allowed'] !== true) {
            return $this->sendLimitResponse($result);
        }

        $this->rememberVerifyToken($nim, $verifyToken);

        return $this->success([
            'email_masked' => $this->maskEmail($email),
            'expires_in' => (int) $result['expires_in'],
            'resend_after' => (int) $result['resend_after'],
        ], 'Kode OTP telah dikirim ke email terdaftar.');
    }

    /**
     * Sends a new OTP for a pending registration in this browser session.
     */
    public function resendOtp(Request $request): Response
    {
        $nim = $this->trimmedString($request, 'nim');

        $validator = new Validator(['nim' => $nim]);
        $validator
            ->required('nim', 'NIM')
            ->string('nim', 'NIM')
            ->max('nim', 20, 'NIM');

        if ($validator->fails()) {
            return $this->fail('Data tidak valid.', 422, $validator->errors(), 'VALIDATION_ERROR');
        }

        $limited = $this->rateLimited($request, 'resend_otp', $nim);

        if ($limited !== null) {
            return $limited;
        }

        $presentedToken = $this->verifyTokenFor($nim);

        if ($presentedToken === null) {
            return $this->sessionInvalidResponse();
        }

        $student = (new Student())->findActiveByNim($nim);

        if ($student === null) {
            return $this->studentNotFound();
        }

        $email = (string) $student['email'];

        if ($this->accountExists($nim, $email)) {
            return $this->accountExistsResponse();
        }

        $otp = $this->generateOtp();
        $verifyToken = bin2hex(random_bytes(32));
        $settings = $this->otpSettings();

        try {
            $result = (new RegistrationOtp())->resend(
                $nim,
                $email,
                password_hash($otp, PASSWORD_DEFAULT),
                password_hash($verifyToken, PASSWORD_DEFAULT),
                $presentedToken,
                (int) $settings['max_attempts'],
                (int) $settings['ttl_seconds'],
                (int) $settings['resend_cooldown_seconds'],
                (int) $settings['max_sends_per_hour'],
                (int) $settings['send_window_seconds'],
                $request->ip(),
                $this->deliveryCallback($student, $otp, (int) $settings['ttl_seconds'])
            );
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                return $this->conflictResponse();
            }

            throw $exception;
        } catch (RuntimeException $exception) {
            return $this->emailFailureResponse();
        }

        if ($result['allowed'] !== true) {
            if ($result['status'] === 'invalid_token') {
                return $this->sessionInvalidResponse();
            }

            if ($result['status'] === 'not_found') {
                return $this->otpNotFoundResponse();
            }

            return $this->sendLimitResponse($result);
        }

        $this->rememberVerifyToken($nim, $verifyToken);

        return $this->success([
            'email_masked' => $this->maskEmail($email),
            'expires_in' => (int) $result['expires_in'],
            'resend_after' => (int) $result['resend_after'],
        ], 'Kode OTP baru telah dikirim ke email terdaftar.');
    }

    /**
     * Verifies the OTP and creates the Mahasiswa account.
     */
    public function verify(Request $request): Response
    {
        $nim = $this->trimmedString($request, 'nim');
        $otp = $this->trimmedString($request, 'otp');

        $validator = new Validator(['nim' => $nim, 'otp' => $otp]);
        $validator
            ->required('nim', 'NIM')
            ->string('nim', 'NIM')
            ->max('nim', 20, 'NIM')
            ->required('otp', 'Kode OTP')
            ->string('otp', 'Kode OTP');

        if ($validator->fails()) {
            return $this->fail('Data verifikasi tidak valid.', 422, $validator->errors(), 'VALIDATION_ERROR');
        }

        if (preg_match('/^\d{6}$/', $otp) !== 1) {
            return $this->fail(
                'Kode OTP harus 6 digit angka.',
                422,
                ['otp' => 'Kode OTP harus 6 digit angka.'],
                'VALIDATION_ERROR'
            );
        }

        $limited = $this->rateLimited($request, 'verify', $nim);

        if ($limited !== null) {
            return $limited;
        }

        $presentedToken = $this->verifyTokenFor($nim);

        if ($presentedToken === null) {
            return $this->sessionInvalidResponse();
        }

        $settings = $this->otpSettings();

        $result = (new RegistrationOtp())->verifyAndCreateUser(
            $nim,
            $otp,
            $presentedToken,
            (int) $settings['max_attempts']
        );

        switch ((string) $result['status']) {
            case 'created':
                $user = (new User())->findById((int) $result['user_id']);
                $this->forgetVerifyToken($nim);

                return $this->success([
                    'user' => User::publicData($user ?? []),
                    'redirect' => $this->baseUrl() . '/login',
                ], 'Registrasi berhasil. Silakan login.', 201);

            case 'account_exists':
            case 'consumed':
                $this->forgetVerifyToken($nim);

                return $this->accountExistsResponse();

            case 'invalid_otp':
                return $this->jsonError(
                    'Kode OTP salah.',
                    422,
                    'OTP_INVALID',
                    ['remaining_attempts' => (int) ($result['remaining_attempts'] ?? 0)]
                );

            case 'locked':
                return $this->jsonError(
                    'Batas percobaan verifikasi telah tercapai. Silakan minta kode OTP baru.',
                    429,
                    'OTP_ATTEMPTS_EXCEEDED'
                );

            case 'expired':
                return $this->jsonError(
                    'Kode OTP sudah kedaluwarsa. Silakan minta kode OTP baru.',
                    422,
                    'OTP_EXPIRED'
                );

            case 'invalid_token':
                $this->forgetVerifyToken($nim);

                return $this->sessionInvalidResponse();

            case 'student_unavailable':
                return $this->studentNotFound();

            case 'conflict':
                return $this->conflictResponse();

            default:
                return $this->otpNotFoundResponse();
        }
    }

    /**
     * @param array<string, mixed> $student
     * @return callable(): void
     */
    private function deliveryCallback(array $student, string $otp, int $ttlSeconds): callable
    {
        return function () use ($student, $otp, $ttlSeconds): void {
            try {
                $mailer = Mailer::fromConfig();
                $this->sendOtpEmail(
                    $mailer,
                    (string) $student['email'],
                    (string) $student['name'],
                    $otp,
                    $ttlSeconds
                );
            } catch (Throwable $exception) {
                // Never expose the transport error (or the OTP) to the client.
                throw new RuntimeException('Pengiriman email OTP gagal.', 0, $exception);
            }
        };
    }

    private function sendOtpEmail(
        Mailer $mailer,
        string $to,
        string $name,
        string $otp,
        int $ttlSeconds
    ): void {
        $minutes = max(1, (int) ceil($ttlSeconds / 60));
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $htmlBody = '<h2>Verifikasi Registrasi CampusEvent</h2>'
            . '<p>Halo ' . $safeName . ',</p>'
            . '<p>Kode OTP registrasi Anda:</p>'
            . '<p style="font-size:24px;font-weight:bold;letter-spacing:4px;">' . $otp . '</p>'
            . '<p>Kode ini berlaku selama ' . $minutes . ' menit dan hanya dapat digunakan sekali.</p>'
            . '<p>Jika Anda tidak merasa melakukan pendaftaran, abaikan email ini.</p>';

        $textBody = "Verifikasi Registrasi CampusEvent\n"
            . "Halo {$name},\n\n"
            . "Kode OTP registrasi Anda: {$otp}\n"
            . "Kode ini berlaku selama {$minutes} menit dan hanya dapat digunakan sekali.\n";

        $mailer->send($to, 'Kode OTP Registrasi CampusEvent', $htmlBody, $textBody);
    }

    private function generateOtp(): string
    {
        $length = (int) ($this->otpSettings()['length'] ?? 6);
        $length = max(4, min(9, $length));
        $max = (10 ** $length) - 1;

        return str_pad((string) random_int(0, $max), $length, '0', STR_PAD_LEFT);
    }

    private function accountExists(string $nim, string $email): bool
    {
        $users = new User();

        return $users->nimExists($nim) || $users->emailExists($email);
    }

    private function rateLimited(Request $request, string $action, string $nim = ''): ?Response
    {
        /** @var array<string, mixed> $rateLimits */
        $rateLimits = is_array($this->config['rate_limit'] ?? null) ? $this->config['rate_limit'] : [];
        /** @var array<string, mixed> $settings */
        $settings = is_array($rateLimits[$action] ?? null)
            ? $rateLimits[$action]
            : ['max_attempts' => 10, 'window_seconds' => 300];

        $key = 'registration:' . $action . ':' . $request->ip();
        if ($nim !== '') {
            $key .= ':' . $nim;
        }

        $result = RateLimiter::attempt(
            $key,
            (int) ($settings['max_attempts'] ?? 10),
            (int) ($settings['window_seconds'] ?? 300)
        );

        if ($result['allowed']) {
            return null;
        }

        return $this->jsonError(
            'Terlalu banyak permintaan. Silakan coba lagi nanti.',
            429,
            'RATE_LIMITED',
            ['retry_after' => $result['retry_after']]
        )->header('Retry-After', (string) $result['retry_after']);
    }

    /**
     * @param array<string, mixed> $result
     */
    private function sendLimitResponse(array $result): Response
    {
        $retryAfter = max(0, (int) ($result['retry_after'] ?? 0));

        switch ((string) ($result['status'] ?? '')) {
            case 'cooldown':
                return $this->jsonError(
                    'Kode OTP baru saja dikirim. Tunggu sebentar sebelum meminta ulang.',
                    429,
                    'OTP_COOLDOWN',
                    ['retry_after' => $retryAfter]
                )->header('Retry-After', (string) max(1, $retryAfter));

            case 'hourly_limit':
                return $this->jsonError(
                    'Batas pengiriman OTP per jam telah tercapai. Silakan coba lagi nanti.',
                    429,
                    'OTP_HOURLY_LIMIT',
                    ['retry_after' => $retryAfter]
                )->header('Retry-After', (string) max(1, $retryAfter));

            case 'consumed':
            case 'not_found':
                return $this->otpNotFoundResponse();

            case 'invalid_token':
                return $this->sessionInvalidResponse();

            default:
                return $this->conflictResponse();
        }
    }

    private function rememberVerifyToken(string $nim, string $token): void
    {
        $key = (string) ($this->config['session_verify_key'] ?? 'registration_verify_tokens');
        $tokens = Session::get($key);
        $tokens = is_array($tokens) ? $tokens : [];
        $tokens[$nim] = $token;

        if (count($tokens) > 10) {
            $tokens = array_slice($tokens, -10, null, true);
        }

        Session::set($key, $tokens);
    }

    private function verifyTokenFor(string $nim): ?string
    {
        $key = (string) ($this->config['session_verify_key'] ?? 'registration_verify_tokens');
        $tokens = Session::get($key);

        if (!is_array($tokens) || !isset($tokens[$nim]) || !is_string($tokens[$nim])) {
            return null;
        }

        return $tokens[$nim] !== '' ? $tokens[$nim] : null;
    }

    private function forgetVerifyToken(string $nim): void
    {
        $key = (string) ($this->config['session_verify_key'] ?? 'registration_verify_tokens');
        $tokens = Session::get($key);

        if (!is_array($tokens)) {
            return;
        }

        unset($tokens[$nim]);
        Session::set($key, $tokens);
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return '***';
        }

        [$local, $domain] = $parts;
        $length = mb_strlen($local);

        if ($length <= 2) {
            $masked = mb_substr($local, 0, 1) . str_repeat('*', max(2, $length));
        } else {
            $masked = mb_substr($local, 0, 1)
                . str_repeat('*', max(2, $length - 2))
                . mb_substr($local, -1);
        }

        return $masked . '@' . $domain;
    }

    private function studentNotFound(): Response
    {
        return $this->jsonError(
            'NIM tidak ditemukan atau tidak aktif.',
            404,
            'STUDENT_NOT_FOUND'
        );
    }

    private function accountExistsResponse(): Response
    {
        return $this->jsonError(
            'NIM atau email sudah terdaftar. Silakan login.',
            409,
            'ACCOUNT_EXISTS'
        );
    }

    private function sessionInvalidResponse(): Response
    {
        return $this->jsonError(
            'Sesi verifikasi tidak valid. Silakan minta kode OTP baru.',
            403,
            'REGISTRATION_SESSION_INVALID'
        );
    }

    private function otpNotFoundResponse(): Response
    {
        return $this->jsonError(
            'Permintaan OTP tidak ditemukan atau sudah digunakan. Silakan mulai ulang.',
            422,
            'OTP_NOT_FOUND'
        );
    }

    private function emailFailureResponse(): Response
    {
        return $this->jsonError(
            'Kode OTP gagal dikirim. Silakan coba lagi.',
            502,
            'EMAIL_DELIVERY_FAILED'
        );
    }

    private function conflictResponse(): Response
    {
        return $this->jsonError(
            'Permintaan registrasi sedang diproses. Silakan coba lagi.',
            409,
            'REGISTRATION_CONFLICT'
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function jsonError(string $message, int $status, string $code, array $data = []): Response
    {
        $payload = [
            'success' => false,
            'message' => $message,
            'code' => $code,
        ];

        if ($data !== []) {
            $payload['data'] = $data;
        }

        return Response::json($payload, $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function otpSettings(): array
    {
        /** @var array<string, mixed> $settings */
        $settings = is_array($this->config['otp'] ?? null) ? $this->config['otp'] : self::DEFAULTS['otp'];

        return $settings;
    }

    private function trimmedString(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? trim($value) : '';
    }

    private function rawString(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : '';
    }
}
