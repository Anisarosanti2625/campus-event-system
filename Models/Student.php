<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Data access for the students master table.
 */
final class Student extends Model
{
    /**
     * Returns an active student by NIM.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveByNim(string $nim): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, nim, name, email, study_program, is_active
             FROM students
             WHERE nim = :nim
               AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute(['nim' => $nim]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Same as findActiveByNim(), but locks the row for the current
     * transaction so identity data cannot change between verification and
     * account creation.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveByNimForUpdate(string $nim): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, nim, name, email, study_program, is_active
             FROM students
             WHERE nim = :nim
               AND is_active = 1
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute(['nim' => $nim]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }
}
