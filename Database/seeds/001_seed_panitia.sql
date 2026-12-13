-- ============================================================
-- Campus Event System - Phase 2
-- File: 001_seed_panitia.sql
-- Tujuan: Membuat akun Panitia awal untuk pengujian.
--
-- Kredensial demo:
--   Email    : panitia@campus.test
--   Password : panitia123
--
-- Password disimpan sebagai hash bcrypt, bukan plaintext.
-- Seeder ini idempotent: aman dijalankan ulang.
-- ============================================================

USE `campus_event_system`;

INSERT INTO `users` (`nim`, `name`, `email`, `password_hash`, `role`)
SELECT
    NULL,
    'Panitia Demo',
    'panitia@campus.test',
    '$2y$10$2bhzoFVLHYkzgzFPgL1.8ezzYAX2PLd8xfEnMgDAdn26AS7TjrS7q',
    'panitia'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1
    FROM `users`
    WHERE `email` = 'panitia@campus.test'
);
