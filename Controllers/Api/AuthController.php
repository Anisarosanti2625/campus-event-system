<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Models\StudentActivation;
use App\Models\User;
use PDOException;

/**
 * REST API authentication endpoints.
 */
final class AuthController extends Controller
{
    /** @var array<string, mixed> */
    private array $loginRateLimit = [];

    private bool $legacyRegistrationEnabled = false;

    public function __construct()
    {
        /** @var array<string, mixed> $authConfig */
        $authConfig = require dirname(__DIR__, 2) . '/Config/auth.php';
        /** @var array<string, mixed> $login */
        $login = is_array($authConfig['login'] ?? null) ? $authConfig['login'] : [];
        $this->loginRateLimit = is_array($login['rate_limit'] ?? null) ? $login['rate_limit'] : [];
        $this->legacyRegistrationEnabled = (bool) ($authConfig['legacy_registration_enabled'] ?? false);
    }
    public function csrf(Request $request): Response
    {
        return $this->success(['csrf_token' => Csrf::token()])
            ->header(Csrf::HEADER_NAME, Csrf::token());
    }

    /**
     * Validates NIM + one-time activation code and returns the simulated
     * student identity only when both are valid and the code is unused.
     */
    public function validateActivation(Request $request): Response
    {
        if (!$this->legacyRegistrationEnabled) {
            return $this->legacyRegistrationDisabled();
        }

        $nim = $this->trimmedString($request, 'nim');
        $activationCode = $this->activationCode($request);

        $validator = new Validator([
            'nim' => $nim,
            'activation_code' => $activationCode,
        ]);
        $validator
            ->required('nim', 'NIM')
            ->string('nim', 'NIM')
            ->max('nim', 20, 'NIM')
            ->required('activation_code', 'Kode aktivasi')
            ->string('activation_code', 'Kode aktivasi')
            ->max('activation_code', 64, 'Kode aktivasi');

        if ($validator->fails()) {
            return $this->fail('Data aktivasi tidak valid.', 422, $validator->errors(), 'VALIDATION_ERROR');
        }

        $activation = (new StudentActivation())->findUnused($nim, $activationCode);

        if ($activation === null) {
            return $this->activationError();
        }

        return $this->success([
            'student' => [
                'nim' => (string) $activation['nim'],
                'name' => (string) $activation['name'],
                'email' => (string) $activation['email'],
            ],
        ], 'Kode aktivasi valid. Lengkapi password untuk membuat akun.');
    }

    public function register(Request $request): Response
    {
        if (!$this->legacyRegistrationEnabled) {
            return $this->legacyRegistrationDisabled();
        }

        $errors = [];
        $role = $request->input('role');

        if ($role !== null && $role !== '') {
            if (!is_string($role) || strtolower(trim($role)) !== 'mahasiswa') {
                $errors['role'] = 'Registrasi publik hanya untuk Mahasiswa.';
            }
        }

        $nim = $this->trimmedString($request, 'nim');
        $activationCode = $this->activationCode($request);
        $password = $this->rawString($request, 'password');
        $passwordConfirmation = $this->rawString($request, 'password_confirmation');

        $validator = new Validator([
            'nim' => $nim,
            'activation_code' => $activationCode,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ]);
        $validator
            ->required('nim', 'NIM')
            ->string('nim', 'NIM')
            ->max('nim', 20, 'NIM')
            ->required('activation_code', 'Kode aktivasi')
            ->string('activation_code', 'Kode aktivasi')
            ->max('activation_code', 64, 'Kode aktivasi')
            ->required('password', 'Password')
            ->string('password', 'Password')
            ->min('password', 8, 'Password')
            ->max('password', 72, 'Password')
            ->required('password_confirmation', 'Konfirmasi password')
            ->string('password_confirmation', 'Konfirmasi password');

        $errors = array_merge($errors, $validator->errors());

        if ($password !== '' && strlen($password) > 72) {
            $errors['password'] = 'Password maksimal 72 byte.';
        }

        if ($password !== $passwordConfirmation && !isset($errors['password_confirmation'])) {
            $errors['password_confirmation'] = 'Konfirmasi password tidak cocok.';
        }

        if ($errors !== []) {
            return $this->fail('Data registrasi tidak valid.', 422, $errors, 'VALIDATION_ERROR');
        }

        try {
            $userId = (new StudentActivation())->consumeAndCreateUser(
                $nim,
                $activationCode,
                password_hash($password, PASSWORD_DEFAULT)
            );
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                $message = $exception->getMessage();

                if (str_contains($message, 'uq_users_email')) {
                    $errors['activation_code'] = 'Email mahasiswa sudah terdaftar.';
                } elseif (str_contains($message, 'uq_users_nim')) {
                    $errors['nim'] = 'NIM sudah terdaftar. Silakan login.';
                } else {
                    $errors['activation_code'] = 'NIM atau email sudah terdaftar.';
                }

                return $this->fail('Data registrasi tidak valid.', 422, $errors, 'VALIDATION_ERROR');
            }

            throw $exception;
        }

        if ($userId === null) {
            return $this->activationError();
        }

        $users = new User();
        $user = $users->findById($userId);

        return $this->success(
            ['user' => User::publicData($user ?? [])],
            'Registrasi Mahasiswa berhasil. Silakan login.',
            201
        );
    }

    public function login(Request $request): Response
    {
        $identifier = $this->trimmedString($request, 'identifier');

        if ($identifier === '') {
            $identifier = $this->trimmedString($request, 'nim');
        }

        if ($identifier === '') {
            $identifier = $this->trimmedString($request, 'email');
        }

        $password = $this->rawString($request, 'password');

        $validator = new Validator([
            'identifier' => $identifier,
            'password' => $password,
        ]);
        $validator
            ->required('identifier', 'NIM atau email')
            ->string('identifier', 'NIM atau email')
            ->max('identifier', 255, 'NIM atau email')
            ->required('password', 'Password')
            ->string('password', 'Password');

        if ($validator->fails()) {
            return $this->fail('Data login tidak valid.', 422, $validator->errors(), 'VALIDATION_ERROR');
        }

        $limited = $this->loginRateLimited($request, $identifier);

        if ($limited !== null) {
            return $limited;
        }

        $users = new User();
        $user = str_contains($identifier, '@')
            ? $users->findByEmail(mb_strtolower($identifier))
            : $users->findByNim($identifier);

        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            return $this->fail('NIM/email atau password salah.', 401, [], 'INVALID_CREDENTIALS');
        }

        $this->clearLoginAttempts($request, $identifier);

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $users->updatePasswordHash((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        Auth::login($user);

        return $this->success([
            'user' => User::publicData($user),
            'csrf_token' => Csrf::token(),
        ], 'Login berhasil.');
    }

    public function logout(Request $request): Response
    {
        Auth::logout();

        return $this->success(['csrf_token' => Csrf::token()], 'Logout berhasil.');
    }

    public function me(Request $request): Response
    {
        /** @var array<string, mixed>|null $user */
        $user = $request->attribute('user');

        if (!is_array($user)) {
            $user = Auth::user();
        }

        if ($user === null) {
            return $this->fail('Autentikasi diperlukan.', 401, [], 'UNAUTHENTICATED');
        }

        return $this->success([
            'user' => User::publicData($user),
            'csrf_token' => Csrf::token(),
        ]);
    }

    private function loginRateLimited(Request $request, string $identifier): ?Response
    {
        $identifier = mb_strtolower(trim($identifier));
        /** @var array<string, mixed> $identifierSettings */
        $identifierSettings = is_array($this->loginRateLimit['identifier'] ?? null)
            ? $this->loginRateLimit['identifier']
            : ['max_attempts' => 5, 'window_seconds' => 300];
        /** @var array<string, mixed> $ipSettings */
        $ipSettings = is_array($this->loginRateLimit['ip'] ?? null)
            ? $this->loginRateLimit['ip']
            : ['max_attempts' => 20, 'window_seconds' => 300];

        $ip = $request->ip();
        $checks = [
            RateLimiter::attempt(
                'login:identifier:' . $ip . ':' . $identifier,
                (int) ($identifierSettings['max_attempts'] ?? 5),
                (int) ($identifierSettings['window_seconds'] ?? 300)
            ),
            RateLimiter::attempt(
                'login:ip:' . $ip,
                (int) ($ipSettings['max_attempts'] ?? 20),
                (int) ($ipSettings['window_seconds'] ?? 300)
            ),
        ];

        foreach ($checks as $result) {
            if ($result['allowed']) {
                continue;
            }

            $retryAfter = max(1, (int) $result['retry_after']);

            return Response::json([
                'success' => false,
                'message' => 'Terlalu banyak percobaan login. Silakan coba lagi nanti.',
                'code' => 'RATE_LIMITED',
                'data' => ['retry_after' => $retryAfter],
            ], 429)->header('Retry-After', (string) $retryAfter);
        }

        return null;
    }

    private function clearLoginAttempts(Request $request, string $identifier): void
    {
        $identifier = mb_strtolower(trim($identifier));

        RateLimiter::reset('login:identifier:' . $request->ip() . ':' . $identifier);
        RateLimiter::reset('login:ip:' . $request->ip());
    }

    private function legacyRegistrationDisabled(): Response
    {
        return $this->fail(
            'Alur registrasi lama sudah tidak digunakan. Gunakan registrasi NIM + OTP email.',
            410,
            [],
            'LEGACY_REGISTRATION_DISABLED'
        );
    }

    private function activationError(): Response
    {
        return $this->fail(
            'NIM atau kode aktivasi tidak valid atau sudah digunakan.',
            422,
            ['activation_code' => 'NIM atau kode aktivasi tidak valid atau sudah digunakan.'],
            'INVALID_ACTIVATION'
        );
    }

    private function trimmedString(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? trim($value) : '';
    }

    private function activationCode(Request $request): string
    {
        return mb_strtoupper($this->trimmedString($request, 'activation_code'));
    }

    private function rawString(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : '';
    }
}
