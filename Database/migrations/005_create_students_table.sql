-- ============================================================
-- Campus Event System - Registration Revision (Fase 1)
-- File: 005_create_students_table.sql
-- Tabel: students
-- Data induk (master) mahasiswa yang menjadi sumber NIM, nama, dan
-- email pada proses registrasi berbasis OTP.
--
-- Catatan:
--   - Tabel baru (additive). Tidak mengubah tabel users, events,
--     tickets, maupun student_activations.
--   - Identitas akun (users) dipisahkan dari identitas master (students).
--     Relasi bersifat logis melalui NIM; users.nim tetap menjadi kunci
--     login dan tidak diubah pada fase ini.
--   - Satu NIM dan satu email hanya boleh muncul satu kali.
-- ============================================================

USE `campus_event_system`;

CREATE TABLE IF NOT EXISTS `students` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nim` VARCHAR(20) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(255) NOT NULL,
    `study_program` VARCHAR(100) NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_students_nim` (`nim`),
    UNIQUE KEY `uq_students_email` (`email`),
    KEY `idx_students_active` (`is_active`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
