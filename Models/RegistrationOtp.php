<?php

declare(strict_types=1);

namespace App\Models;

use PDOException;
use Throwable;

/**
 * Lifecycle of a pending OTP registration.
 *
 * All timestamps written by this model are UTC strings generated with
 * gmdate(). The database server timezone differs from the PHP application
 * timezone, so we never rely on SQL NOW()/CURRENT_TIMESTAMP for OTP logic.
 */
final class RegistrationOtp extends Model
{
    /**
     * Creates or replaces the pending registration for a NIM and sends a new
     * OTP. The email is only considered sent after the callback succeeds; any
     * delivery failure rolls the row back so no unusable OTP is persisted.
     *
     * @param callable(): void $deliver
     * @return array<string, mixed>
     */
    public function start(
        string $nim,
        string $email,
        string $passwordHash,
        string $otpHash,
        string $verifyTokenHash,
        int $maxAttempts,
        int $ttlSeconds,
        int $cooldownSeconds,
        int $maxSendsPerWindow,
        int $sendWindowSeconds,
        string $requestIp,
        callable $deliver
    ): array {
        $this->db->beginTransaction();

        try {
            $row = $this->lockByNim($nim);
            $now = time();

            if (is_array($row)) {
                if ($row['consumed_at'] === null) {
                    $limits = $this->checkSendLimits(
                        $row,
                        $now,
                        $cooldownSeconds,
                        $maxSendsPerWindow,
                        $sendWindowSeconds
                    );

                    if ($limits['allowed'] !== true) {
                        $this->db->rollBack();

                        return $limits;
                    }

                    $sentCount = (int) $limits['sent_count'];
                    $windowStart = (int) $limits['window_start'];
                } else {
                    // A consumed row is kept for audit; restarting registration
                    // for the same NIM resets it instead of inserting a duplicate.
                    $sentCount = 1;
                    $windowStart = $now;
                }

                $expiresAt = $now + $ttlSeconds;

                $update = $this->db->prepare(
                    'UPDATE registration_otps
                     SET email = :email,
                         password_hash = :password_hash,
                         otp_hash = :otp_hash,
                         verify_token_hash = :verify_token_hash,
                         attempts = 0,
                         max_attempts = :max_attempts,
                         sent_count = :sent_count,
                         sent_window_start = :sent_window_start,
                         last_sent_at = :last_sent_at,
                         expires_at = :expires_at,
                         consumed_at = NULL,
                         request_ip = :request_ip,
                         updated_at = :updated_at
                     WHERE id = :id'
                );
                $update->execute([
                    'email' => $email,
                    'password_hash' => $passwordHash,
                    'otp_hash' => $otpHash,
                    'verify_token_hash' => $verifyTokenHash,
                    'max_attempts' => $maxAttempts,
                    'sent_count' => $sentCount,
                    'sent_window_start' => self::formatUtc($windowStart),
                    'last_sent_at' => self::formatUtc($now),
                    'expires_at' => self::formatUtc($expiresAt),
                    'request_ip' => $requestIp !== '' ? $requestIp : null,
                    'updated_at' => self::formatUtc($now),
                    'id' => (int) $row['id'],
                ]);

                if ($update->rowCount() !== 1) {
                    $this->db->rollBack();

                    return ['allowed' => false, 'status' => 'conflict', 'retry_after' => 0];
                }
            } else {
                $expiresAt = $now + $ttlSeconds;
                $insert = $this->db->prepare(
                    'INSERT INTO registration_otps
                        (nim, email, password_hash, otp_hash, verify_token_hash,
                         attempts, max_attempts, sent_count, sent_window_start,
                         last_sent_at, expires_at, consumed_at, request_ip,
                         created_at, updated_at)
                     VALUES
                        (:nim, :email, :password_hash, :otp_hash, :verify_token_hash,
                         0, :max_attempts, 1, :sent_window_start,
                         :last_sent_at, :expires_at, NULL, :request_ip,
                         :created_at, :updated_at)'
                );
                $insert->execute([
                    'nim' => $nim,
                    'email' => $email,
                    'password_hash' => $passwordHash,
                    'otp_hash' => $otpHash,
                    'verify_token_hash' => $verifyTokenHash,
                    'max_attempts' => $maxAttempts,
                    'sent_window_start' => self::formatUtc($now),
                    'last_sent_at' => self::formatUtc($now),
                    'expires_at' => self::formatUtc($expiresAt),
                    'request_ip' => $requestIp !== '' ? $requestIp : null,
                    'created_at' => self::formatUtc($now),
                    'updated_at' => self::formatUtc($now),
                ]);

                $sentCount = 1;
            }

            // Deliver inside the transaction. If the mail transport fails the
            // caller sees the exception and the OTP row is rolled back.
            $deliver();

            $this->db->commit();

            return [
                'allowed' => true,
                'status' => 'sent',
                'expires_at' => $expiresAt,
                'expires_in' => $ttlSeconds,
                'resend_after' => $cooldownSeconds,
                'sent_count' => $sentCount,
            ];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Rotates the OTP for an existing pending registration. The caller must
     * present the verify token from the browser that requested the OTP.
     *
     * @param callable(): void $deliver
     * @return array<string, mixed>
     */
    public function resend(
        string $nim,
        string $email,
        string $otpHash,
        string $verifyTokenHash,
        string $presentedVerifyToken,
        int $maxAttempts,
        int $ttlSeconds,
        int $cooldownSeconds,
        int $maxSendsPerWindow,
        int $sendWindowSeconds,
        string $requestIp,
        callable $deliver
    ): array {
        $this->db->beginTransaction();

        try {
            $row = $this->lockByNim($nim);

            if (!is_array($row)) {
                $this->db->rollBack();

                return ['allowed' => false, 'status' => 'not_found', 'retry_after' => 0];
            }

            if ($row['consumed_at'] !== null) {
                $this->db->rollBack();

                return ['allowed' => false, 'status' => 'consumed', 'retry_after' => 0];
            }

            if (!self::verifyHash($presentedVerifyToken, (string) $row['verify_token_hash'])) {
                $this->db->rollBack();

                return ['allowed' => false, 'status' => 'invalid_token', 'retry_after' => 0];
            }

            $now = time();
            $limits = $this->checkSendLimits(
                $row,
                $now,
                $cooldownSeconds,
                $maxSendsPerWindow,
                $sendWindowSeconds
            );

            if ($limits['allowed'] !== true) {
                $this->db->rollBack();

                return $limits;
            }

            $expiresAt = $now + $ttlSeconds;
            $sentCount = (int) $limits['sent_count'];
            $windowStart = (int) $limits['window_start'];

            $update = $this->db->prepare(
                'UPDATE registration_otps
                 SET email = :email,
                     otp_hash = :otp_hash,
                     verify_token_hash = :verify_token_hash,
                     attempts = 0,
                     max_attempts = :max_attempts,
                     sent_count = :sent_count,
                     sent_window_start = :sent_window_start,
                     last_sent_at = :last_sent_at,
                     expires_at = :expires_at,
                     request_ip = :request_ip,
                     updated_at = :updated_at
                 WHERE id = :id
                   AND consumed_at IS NULL'
            );
            $update->execute([
                'email' => $email,
                'otp_hash' => $otpHash,
                'verify_token_hash' => $verifyTokenHash,
                'max_attempts' => $maxAttempts,
                'sent_count' => $sentCount,
                'sent_window_start' => self::formatUtc($windowStart),
                'last_sent_at' => self::formatUtc($now),
                'expires_at' => self::formatUtc($expiresAt),
                'request_ip' => $requestIp !== '' ? $requestIp : null,
                'updated_at' => self::formatUtc($now),
                'id' => (int) $row['id'],
            ]);

            if ($update->rowCount() !== 1) {
                $this->db->rollBack();

                return ['allowed' => false, 'status' => 'conflict', 'retry_after' => 0];
            }

            $deliver();

            $this->db->commit();

            return [
                'allowed' => true,
                'status' => 'sent',
                'expires_at' => $expiresAt,
                'expires_in' => $ttlSeconds,
                'resend_after' => $cooldownSeconds,
                'sent_count' => $sentCount,
            ];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Verifies the OTP and atomically creates the Mahasiswa account.
     *
     * @return array<string, mixed>
     */
    public function verifyAndCreateUser(
        string $nim,
        string $otp,
        string $presentedVerifyToken,
        int $defaultMaxAttempts
    ): array {
        $this->db->beginTransaction();

        try {
            $row = $this->lockByNim($nim);

            if (!is_array($row)) {
                $this->db->rollBack();

                return ['status' => 'not_found'];
            }

            if ($row['consumed_at'] !== null) {
                $this->db->rollBack();

                return ['status' => 'consumed'];
            }

            if (!self::verifyHash($presentedVerifyToken, (string) $row['verify_token_hash'])) {
                $this->db->rollBack();

                return ['status' => 'invalid_token'];
            }

            $now = time();
            $expiresAt = self::parseUtc((string) $row['expires_at']);

            if ($expiresAt !== null && $expiresAt <= $now) {
                $this->db->rollBack();

                return ['status' => 'expired'];
            }

            $attempts = (int) $row['attempts'];
            $maxAttempts = (int) $row['max_attempts'] > 0
                ? (int) $row['max_attempts']
                : $defaultMaxAttempts;

            if ($attempts >= $maxAttempts) {
                $this->db->rollBack();

                return ['status' => 'locked', 'remaining_attempts' => 0];
            }

            if (!self::verifyHash($otp, (string) $row['otp_hash'])) {
                $attempts++;

                $updateAttempts = $this->db->prepare(
                    'UPDATE registration_otps
                     SET attempts = :attempts, updated_at = :updated_at
                     WHERE id = :id
                       AND consumed_at IS NULL'
                );
                $updateAttempts->execute([
                    'attempts' => $attempts,
                    'updated_at' => self::formatUtc($now),
                    'id' => (int) $row['id'],
                ]);

                $this->db->commit();

                if ($attempts >= $maxAttempts) {
                    return ['status' => 'locked', 'remaining_attempts' => 0];
                }

                return [
                    'status' => 'invalid_otp',
                    'remaining_attempts' => max(0, $maxAttempts - $attempts),
                ];
            }

            // Identity always comes from the server-side students table.
            $students = new Student($this->db);
            $student = $students->findActiveByNimForUpdate($nim);

            if (!is_array($student)) {
                $this->db->rollBack();

                return ['status' => 'student_unavailable'];
            }

            $users = new User($this->db);
            $email = (string) $student['email'];

            if ($users->nimExists($nim) || $users->emailExists($email)) {
                $this->markConsumed((int) $row['id'], $now);
                $this->db->commit();

                return ['status' => 'account_exists'];
            }

            try {
                $userId = $users->createMahasiswa(
                    (string) $student['nim'],
                    (string) $student['name'],
                    $email,
                    (string) $row['password_hash']
                );
            } catch (PDOException $exception) {
                if ((string) $exception->getCode() === '23000') {
                    $this->markConsumed((int) $row['id'], $now);
                    $this->db->commit();

                    return ['status' => 'account_exists'];
                }

                throw $exception;
            }

            $consumed = $this->db->prepare(
                'UPDATE registration_otps
                 SET consumed_at = :consumed_at, updated_at = :updated_at
                 WHERE id = :id
                   AND consumed_at IS NULL'
            );
            $consumed->execute([
                'consumed_at' => self::formatUtc($now),
                'updated_at' => self::formatUtc($now),
                'id' => (int) $row['id'],
            ]);

            if ($consumed->rowCount() !== 1) {
                $this->db->rollBack();

                return ['status' => 'conflict'];
            }

            $this->db->commit();

            return ['status' => 'created', 'user_id' => $userId];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lockByNim(string $nim): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT *
             FROM registration_otps
             WHERE nim = :nim
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute(['nim' => $nim]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function checkSendLimits(
        array $row,
        int $now,
        int $cooldownSeconds,
        int $maxSendsPerWindow,
        int $sendWindowSeconds
    ): array {
        $lastSentAt = self::parseUtc((string) ($row['last_sent_at'] ?? ''));

        if (
            $lastSentAt !== null
            && $cooldownSeconds > 0
            && $now < $lastSentAt + $cooldownSeconds
        ) {
            return [
                'allowed' => false,
                'status' => 'cooldown',
                'retry_after' => max(1, $lastSentAt + $cooldownSeconds - $now),
            ];
        }

        $windowStart = self::parseUtc((string) ($row['sent_window_start'] ?? '')) ?? $now;
        $sentCount = max(0, (int) ($row['sent_count'] ?? 0));
        $windowSeconds = max(1, $sendWindowSeconds);

        if ($now - $windowStart >= $windowSeconds) {
            return [
                'allowed' => true,
                'sent_count' => 1,
                'window_start' => $now,
            ];
        }

        if ($maxSendsPerWindow > 0 && $sentCount >= $maxSendsPerWindow) {
            return [
                'allowed' => false,
                'status' => 'hourly_limit',
                'retry_after' => max(1, $windowStart + $windowSeconds - $now),
            ];
        }

        return [
            'allowed' => true,
            'sent_count' => $sentCount + 1,
            'window_start' => $windowStart,
        ];
    }

    private function markConsumed(int $id, int $now): void
    {
        $stmt = $this->db->prepare(
            'UPDATE registration_otps
             SET consumed_at = :consumed_at, updated_at = :updated_at
             WHERE id = :id
               AND consumed_at IS NULL'
        );
        $stmt->execute([
            'consumed_at' => self::formatUtc($now),
            'updated_at' => self::formatUtc($now),
            'id' => $id,
        ]);
    }

    private static function verifyHash(string $value, string $hash): bool
    {
        if ($value === '' || $hash === '') {
            return false;
        }

        return password_verify($value, $hash);
    }

    private static function formatUtc(int $timestamp): string
    {
        return gmdate('Y-m-d H:i:s', $timestamp);
    }

    private static function parseUtc(string $value): ?int
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $timestamp = strtotime($value . ' UTC');

        return $timestamp === false ? null : $timestamp;
    }
}
