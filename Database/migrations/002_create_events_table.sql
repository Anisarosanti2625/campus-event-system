-- ============================================================
-- Campus Event System - Phase 2
-- File: 002_create_events_table.sql
-- Tabel: events
-- Menyimpan event, kuota, dan counter tiket terbit.
-- ============================================================

USE `campus_event_system`;

CREATE TABLE IF NOT EXISTS `events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `created_by` BIGINT UNSIGNED NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `description` TEXT NOT NULL,
    `location` VARCHAR(255) NOT NULL,
    `starts_at` DATETIME NOT NULL,
    `ends_at` DATETIME NULL DEFAULT NULL,
    `quota` INT UNSIGNED NOT NULL,
    `tickets_issued` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_events_created_by` (`created_by`),
    KEY `idx_events_starts_at` (`starts_at`),
    CONSTRAINT `fk_events_creator`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,
    CONSTRAINT `chk_events_quota` CHECK (`quota` >= 0),
    CONSTRAINT `chk_events_issued` CHECK (`tickets_issued` <= `quota`),
    CONSTRAINT `chk_events_time` CHECK (`ends_at` IS NULL OR `ends_at` > `starts_at`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
