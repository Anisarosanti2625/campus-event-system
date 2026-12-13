-- ============================================================
-- Campus Event System - Registration Revision
-- File: 004_create_student_activations_table.sql
-- Tabel: student_activations
-- Menyimpan data mahasiswa simulasi beserta kode aktivasi satu kali.
-- Akun Mahasiswa hanya dibuat setelah NIM + kode aktivasi cocok dan
-- kode tersebut belum pernah digunakan.
--
-- Catatan:
--   - Tabel ini bersifat tambahan (additive); tidak mengubah tabel users,
--     events, maupun tickets yang sudah ada.
--   - Satu NIM hanya boleh memiliki satu baris data aktivasi.
-- ============================================================

USE `campus_event_system`;

CREATE TABLE IF NOT EXISTS `student_activations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nim` VARCHAR(20) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(255) NOT NULL,
    `activation_code` VARCHAR(64) NOT NULL,
    `used_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_student_activations_nim` (`nim`),
    UNIQUE KEY `uq_student_activations_email` (`email`),
    UNIQUE KEY `uq_student_activations_code` (`activation_code`),
    KEY `idx_student_activations_used` (`used_at`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
