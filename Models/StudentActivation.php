<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Data access for simulated student records and one-time activation codes.
 */
final class StudentActivation extends Model
{
    /**
     * Returns the simulated student data only when NIM + code match and the
     * code has not been used. Used/invalid combinations return null so the
     * caller cannot distinguish them or leak student data.
     *
     * @return array<string, mixed>|null
     */
    public function findUnused(string $nim, string $activationCode): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, nim, name, email
             FROM student_activations
             WHERE nim = :nim
               AND activation_code = :activation_code
               AND used_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([
            'nim' => $nim,
            'activation_code' => $activationCode,
        ]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Atomically consumes an unused activation code and creates the Mahasiswa
     * account using the server-side simulated student data.
     *
     * @return int|null Created user ID, or null when the code is invalid/used.
     */
    public function consumeAndCreateUser(string $nim, string $activationCode, string $passwordHash): ?int
    {
        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare(
                'SELECT id, nim, name, email
                 FROM student_activations
                 WHERE nim = :nim
                   AND activation_code = :activation_code
                   AND used_at IS NULL
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmt->execute([
                'nim' => $nim,
                'activation_code' => $activationCode,
            ]);
            $activation = $stmt->fetch();

            if (!is_array($activation)) {
                $this->db->rollBack();

                return null;
            }

            $users = new User($this->db);
            $userId = $users->createMahasiswa(
                (string) $activation['nim'],
                (string) $activation['name'],
                (string) $activation['email'],
                $passwordHash
            );

            $update = $this->db->prepare(
                'UPDATE student_activations
                 SET used_at = NOW()
                 WHERE id = :id AND used_at IS NULL'
            );
            $update->execute(['id' => (int) $activation['id']]);

            if ($update->rowCount() !== 1) {
                $this->db->rollBack();

                return null;
            }

            $this->db->commit();

            return $userId;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }
}
