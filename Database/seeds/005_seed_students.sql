-- ============================================================
-- Campus Event System - Registration Revision (Fase 1)
-- File: 005_seed_students.sql
-- Tujuan: Mengisi tabel students dari data yang SUDAH ADA tanpa
--         mengubah atau menghapus data lama.
--
-- Sumber data (read-only terhadap sumbernya):
--   1. student_activations -> data mahasiswa simulasi (master demo).
--   2. users (role = mahasiswa) -> backfill akun Mahasiswa existing
--      agar setiap akun memiliki padanan pada data induk.
--
-- Sifat seeder:
--   - Idempotent (aman dijalankan berulang).
--   - Hanya INSERT; tidak ada UPDATE, DELETE, DROP, atau TRUNCATE.
--   - Baris dilewati bila NIM atau email sudah ada di students.
--   - Data pada users dan student_activations tidak diubah.
-- ============================================================

USE `campus_event_system`;

-- 1) Data master demo dari student_activations (legacy).
INSERT INTO `students` (`nim`, `name`, `email`)
SELECT sa.`nim`, sa.`name`, sa.`email`
FROM `student_activations` AS sa
WHERE NOT EXISTS (
    SELECT 1 FROM `students` AS s WHERE s.`nim` = sa.`nim`
)
AND NOT EXISTS (
    SELECT 1 FROM `students` AS s WHERE s.`email` = sa.`email`
);

-- 2) Backfill akun Mahasiswa yang sudah terdaftar pada tabel users.
INSERT INTO `students` (`nim`, `name`, `email`)
SELECT u.`nim`, u.`name`, u.`email`
FROM `users` AS u
WHERE u.`role` = 'mahasiswa'
  AND u.`nim` IS NOT NULL
  AND u.`nim` <> ''
  AND NOT EXISTS (
      SELECT 1 FROM `students` AS s WHERE s.`nim` = u.`nim`
  )
  AND NOT EXISTS (
      SELECT 1 FROM `students` AS s WHERE s.`email` = u.`email`
  );
