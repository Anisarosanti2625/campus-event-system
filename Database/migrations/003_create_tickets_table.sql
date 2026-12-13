-- ============================================================
-- Campus Event System - Phase 2
-- File: 003_create_tickets_table.sql
-- Tabel: tickets
-- Menyimpan tiket elektronik dan status check-in.
-- ============================================================

USE `campus_event_system`;

CREATE TABLE IF NOT EXISTS `tickets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `event_id` BIGINT UNSIGNED NOT NULL,
    `ticket_code` VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `status` ENUM('issued', 'checked_in') NOT NULL DEFAULT 'issued',
    `issued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `checked_in_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tickets_code` (`ticket_code`),
    UNIQUE KEY `uq_tickets_user_event` (`user_id`, `event_id`),
    KEY `idx_tickets_event_status` (`event_id`, `status`),
    CONSTRAINT `fk_tickets_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,
    CONSTRAINT `fk_tickets_event`
        FOREIGN KEY (`event_id`) REFERENCES `events` (`id`)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,
    CONSTRAINT `chk_tickets_status_checkin` CHECK (
        (`status` = 'issued' AND `checked_in_at` IS NULL)
        OR
        (`status` = 'checked_in' AND `checked_in_at` IS NOT NULL)
    ),
    CONSTRAINT `chk_tickets_code_nonempty` CHECK (`ticket_code` <> '')
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
