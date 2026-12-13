<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Data access for the users table.
 */
final class User extends Model
{
    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, nim, name, email, password_hash, role, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, nim, name, email, password_hash, role, created_at, updated_at
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByNim(string $nim): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, nim, name, email, password_hash, role, created_at, updated_at
             FROM users
             WHERE nim = :nim
             LIMIT 1'
        );
        $stmt->execute(['nim' => $nim]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function emailExists(string $email): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);

        return $stmt->fetchColumn() !== false;
    }

    public function nimExists(string $nim): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE nim = :nim LIMIT 1');
        $stmt->execute(['nim' => $nim]);

        return $stmt->fetchColumn() !== false;
    }

    public function createMahasiswa(string $nim, string $name, string $email, string $passwordHash): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO users (nim, name, email, password_hash, role)
             VALUES (:nim, :name, :email, :password_hash, 'mahasiswa')"
        );
        $stmt->execute([
            'nim' => $nim,
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $stmt = $this->db->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
        $stmt->execute([
            'password_hash' => $passwordHash,
            'id' => $id,
        ]);
    }

    /**
     * Strips sensitive fields before sending user data to the client.
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    public static function publicData(array $user): array
    {
        $allowed = ['id', 'nim', 'name', 'email', 'role', 'created_at', 'updated_at'];

        return array_intersect_key($user, array_flip($allowed));
    }
}
