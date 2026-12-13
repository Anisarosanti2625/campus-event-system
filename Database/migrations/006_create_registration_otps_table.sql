-- ============================================================
-- Campus Event System - Registration Revision (Fase 1)
-- File: 006_create_registration_otps_table.sql
-- Tabel: registration_otps
-- Menyimpan permintaan registrasi yang belum terverifikasi beserta
-- hash password, hash OTP, masa berlaku, dan penghitung percobaan.
--
-- Catatan:
--   - Tabel baru (additive). Tidak mengubah tabel yang sudah ada.
--   - Password dan OTP tidak pernah disimpan dalam bentuk plaintext.
--   - Satu NIM hanya boleh memiliki satu permintaan registrasi aktif
--     (unique uq_registration_otps_nim). Permintaan ulang akan
--     memperbarui baris yang sama dan mengganti OTP lama.
--   - Akun users baru dibuat setelah OTP terverifikasi; baris ini
--     kemudian ditandai consumed_at.
-- ============================================================

USE `campus_event_system`;

CREATE TABLE IF NOT EXISTS `registration_otps` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nim` VARCHAR(20) NOT NULL,
    `email` VARCHAR(255) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `otp_hash` VARCHAR(255) NOT NULL,
    `verify_token_hash` VARCHAR(255) NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `sent_count` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `sent_window_start` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_sent_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME NOT NULL,
    `consumed_at` DATETIME NULL DEFAULT NULL,
    `request_ip` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_registration_otps_nim` (`nim`),
    KEY `idx_registration_otps_expires` (`expires_at`),
    KEY `idx_registration_otps_consumed` (`consumed_at`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
