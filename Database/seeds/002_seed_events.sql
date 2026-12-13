-- ============================================================
-- Campus Event System - Phase 2
-- File: 002_seed_events.sql
-- Tujuan: Membuat data event contoh untuk pengujian.
-- Jalankan setelah 001_seed_panitia.sql.
-- Seeder ini idempotent: event tidak akan terduplikasi.
-- ============================================================

USE `campus_event_system`;

SET @panitia_id = (
    SELECT `id`
    FROM `users`
    WHERE `email` = 'panitia@campus.test'
      AND `role` = 'panitia'
    LIMIT 1
);

-- Event 1: kuota normal
SET @event_seminar_exists = (
    SELECT COUNT(*)
    FROM `events`
    WHERE `created_by` = @panitia_id
      AND `name` = 'Seminar Teknologi Kampus'
);

INSERT INTO `events`
    (`created_by`, `name`, `description`, `location`, `starts_at`, `ends_at`, `quota`)
SELECT
    @panitia_id,
    'Seminar Teknologi Kampus',
    'Seminar tentang perkembangan teknologi dan peluang karier di industri digital.',
    'Aula Gedung A',
    DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 7 DAY), INTERVAL 9 HOUR),
    DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 7 DAY), INTERVAL 12 HOUR),
    100
FROM DUAL
WHERE @panitia_id IS NOT NULL
  AND @event_seminar_exists = 0;

-- Event 2: kuota normal
SET @event_workshop_exists = (
    SELECT COUNT(*)
    FROM `events`
    WHERE `created_by` = @panitia_id
      AND `name` = 'Workshop UI/UX'
);

INSERT INTO `events`
    (`created_by`, `name`, `description`, `location`, `starts_at`, `ends_at`, `quota`)
SELECT
    @panitia_id,
    'Workshop UI/UX',
    'Workshop praktik desain antarmuka dan pengalaman pengguna untuk aplikasi kampus.',
    'Lab Komputer B',
    DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 10 DAY), INTERVAL 13 HOUR),
    DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 10 DAY), INTERVAL 16 HOUR),
    50
FROM DUAL
WHERE @panitia_id IS NOT NULL
  AND @event_workshop_exists = 0;

-- Event 3: kuota kecil untuk pengujian konkurensi/overselling
SET @event_quota_test_exists = (
    SELECT COUNT(*)
    FROM `events`
    WHERE `created_by` = @panitia_id
      AND `name` = 'Uji Kuota Tiket'
);

INSERT INTO `events`
    (`created_by`, `name`, `description`, `location`, `starts_at`, `ends_at`, `quota`)
SELECT
    @panitia_id,
    'Uji Kuota Tiket',
    'Event khusus untuk menguji klaim tiket secara bersamaan dengan kuota terbatas.',
    'Ruang Seminar C',
    DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 14 DAY), INTERVAL 10 HOUR),
    DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 14 DAY), INTERVAL 12 HOUR),
    5
FROM DUAL
WHERE @panitia_id IS NOT NULL
  AND @event_quota_test_exists = 0;
