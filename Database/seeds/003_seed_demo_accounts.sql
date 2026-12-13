-- ============================================================
-- Campus Event System - Phase 9 (revised)
-- File: 003_seed_demo_accounts.sql
-- Tujuan: Menyiapkan akun demo Panitia untuk demonstrasi lokal.
--
-- Akun Mahasiswa demo tidak lagi dibuat langsung di sini. Registrasi
-- Mahasiswa menggunakan NIM + kode aktivasi satu kali dari data
-- mahasiswa simulasi. Jalankan:
--   Database/seeds/004_seed_student_activations.sql
-- lalu daftarkan NIM demo melalui halaman /register.
--
-- Kredensial demo Panitia:
--   Email    : panitia@campus.test
--   Password : panitia123
--
-- Password disimpan sebagai hash bcrypt, bukan plaintext.
-- Seeder ini idempotent: aman dijalankan berulang kali.
-- Jalankan setelah database dan tabel dibuat.
-- ============================================================

USE `campus_event_system`;

-- Akun Panitia demo (tidak memerlukan NIM).
INSERT INTO `users` (`nim`, `name`, `email`, `password_hash`, `role`)
SELECT
    NULL,
    'Panitia Demo',
    'panitia@campus.test',
    '$2y$10$2bhzoFVLHYkzgzFPgL1.8ezzYAX2PLd8xfEnMgDAdn26AS7TjrS7q',
    'panitia'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `users` WHERE `email` = 'panitia@campus.test'
);
