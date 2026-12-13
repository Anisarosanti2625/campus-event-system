-- ============================================================
-- Campus Event System - Registration Revision
-- File: 004_seed_student_activations.sql
-- Tujuan: Menyediakan data mahasiswa simulasi + kode aktivasi satu kali
--         untuk pengujian/demo registrasi Mahasiswa.
--
-- Kode aktivasi demo (satu kali pakai):
--   NIM 20240001 | Kode DEMO-MHS-2024-0001 | Mahasiswa Demo
--   NIM 20240002 | Kode DEMO-MHS-2024-0002 | Budi Santoso
--   NIM 20240003 | Kode DEMO-MHS-2024-0003 | Siti Aminah
--
-- Seeder ini idempotent: baris yang sudah ada (termasuk yang sudah
-- digunakan) tidak diubah dan tidak dihapus. Baris tidak ditambahkan
-- apabila NIM tersebut sudah memiliki akun pada tabel users.
-- ============================================================

USE `campus_event_system`;

INSERT INTO `student_activations` (`nim`, `name`, `email`, `activation_code`)
SELECT '20240001', 'Mahasiswa Demo', 'mahasiswa@campus.test', 'DEMO-MHS-2024-0001'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `student_activations` WHERE `nim` = '20240001'
)
AND NOT EXISTS (
    SELECT 1 FROM `users` WHERE `nim` = '20240001' OR `email` = 'mahasiswa@campus.test'
);

INSERT INTO `student_activations` (`nim`, `name`, `email`, `activation_code`)
SELECT '20240002', 'Budi Santoso', 'budi.santoso@campus.test', 'DEMO-MHS-2024-0002'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `student_activations` WHERE `nim` = '20240002'
)
AND NOT EXISTS (
    SELECT 1 FROM `users` WHERE `nim` = '20240002' OR `email` = 'budi.santoso@campus.test'
);

INSERT INTO `student_activations` (`nim`, `name`, `email`, `activation_code`)
SELECT '20240003', 'Siti Aminah', 'siti.aminah@campus.test', 'DEMO-MHS-2024-0003'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `student_activations` WHERE `nim` = '20240003'
)
AND NOT EXISTS (
    SELECT 1 FROM `users` WHERE `nim` = '20240003' OR `email` = 'siti.aminah@campus.test'
);
