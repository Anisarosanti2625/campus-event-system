-- ============================================================
-- Campus Event System - Phase 2
-- File: 001_create_users_table.sql
-- Tabel: users
-- Menyimpan akun Mahasiswa dan Panitia.
-- ============================================================

USE `campus_event_system`;

CREATE TABLE IF NOT EXISTS `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nim` VARCHAR(20) NULL DEFAULT NULL,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(255) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('mahasiswa', 'panitia') NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_nim` (`nim`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role` (`role`),
    CONSTRAINT `chk_users_nim_role` CHECK (
        (`role` = 'mahasiswa' AND `nim` IS NOT NULL AND `nim` <> '')
        OR
        (`role` = 'panitia' AND `nim` IS NULL)
    )
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
