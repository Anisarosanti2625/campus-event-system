# Bukti Hasil Pengujian

Folder ini menyimpan bukti pengujian permanen untuk seluruh tahap
pengembangan. Seluruh pengujian yang mengubah data dijalankan pada **database
dan salinan aplikasi uji terpisah**, sehingga database utama tidak tersentuh.
Lingkungan uji dibersihkan setelah bukti disimpan.

## Ringkasan

| Pengujian | Cakupan | Hasil | Bukti |
|---|---|---|---|
| TASK 6.9 | 100 permintaan klaim bersamaan, kuota 5 | **LULUS** (5 berhasil, 95 ditolak kuota, 0 duplikat, 0 overselling) | [`task-6.9-concurrency/`](task-6.9-concurrency/README.md) |
| TASK 8 | Pengujian sistem end-to-end (registrasi, login, role, event, klaim, QR, verifikasi, check-in, kondisi gagal) | **LULUS** (49/49 pemeriksaan) | [`task-8-system/`](task-8-system/README.md) |
| TASK 10 | Registrasi NIM + kode aktivasi satu kali, login NIM, keamanan, dan regresi fitur utama | **LULUS** (51/51 pemeriksaan) | [`task-10-auth/`](task-10-auth/README.md) |
| FASE 2 | Infrastruktur email (PHPMailer + Mailpit) dan pengiriman email percobaan | **LULUS** (1 pesan tertangkap Mailpit) | [`phase-2-mail/`](phase-2-mail/README.md) |
| FASE 3 | Backend registrasi NIM + OTP email: lookup, kirim/resend OTP, verifikasi, pembuatan akun, rate limit, dan keamanan | **LULUS** (71/71 pemeriksaan) | [`phase-3-otp/`](phase-3-otp/README.md) |
| FASE 4 | UI/JS registrasi NIM + OTP email: alur bertahap, identitas server, email ter-mask, countdown/resend, error OTP, responsif, dan regresi login/fitur | **LULUS** (58/58 pemeriksaan) | [`phase-4-ui/`](phase-4-ui/README.md) |
| FASE 5 | Audit keamanan akhir & regresi: CSRF, session, rate limit login, otorisasi, klaim/kuota, QR lokal/check-in, XSS, SQLi, paparan file, higiene Git, dan hardening konfigurasi | **LULUS** (67/67 pemeriksaan; temuan F-01–F-08 diperbaiki) | [`phase-5-security/`](phase-5-security/README.md) |

## TASK 6.9 — Konkurensi Klaim Tiket

- Skenario: 100 Mahasiswa berbeda mengirim klaim hampir bersamaan pada event
  dengan sisa kuota 5.
- Hasil: `success=5`, `quota_rejected=95`, `duplicate_rejected=0`,
  `unexpected=0`, `max_in_flight=100`.
- Invarian DB: 5 tiket, 5 user unik, 0 duplikat, kode unik, `tickets_issued=5`,
  tanpa overselling.
- Klaim ulang pemenang → `TICKET_ALREADY_CLAIMED`; peserta kalah → `QUOTA_EXHAUSTED`.
- Berkas: `README.md`, `result.json`, `requests.csv`, `main-db-snapshot.json`.

## TASK 8 — Pengujian Sistem

- 40 pemeriksaan fungsional + 9 pemeriksaan integritas database = **49/49 LULUS**.
- Mencakup registrasi & login Mahasiswa, login Panitia, pembatasan role,
  pengelolaan event, pencarian/detail, klaim tiket, pencegahan tiket ganda,
  pembatasan kuota, QR Code, verifikasi, check-in, dan penanganan kegagalan.
- Berkas: `README.md`, `result.json`, `main-db-snapshot.json`.

## FASE 3 — Backend Registrasi OTP

- 71 pemeriksaan end-to-end = **71/71 LULUS**.
- Mencakup CSRF, lookup NIM (valid/tidak ditemukan/tidak aktif/sudah
  terdaftar), validasi password, pengiriman OTP, verifikasi, pembuatan akun
  dari data `students`, OTP salah/kedaluwarsa/batas percobaan, cooldown
  resend, batas kirim per jam, kegagalan email, konkurensi dua verifikasi,
  binding verify token ke sesi browser, rate limit, dan pemindaian kebocoran
  OTP/password.
- Database utama diverifikasi tidak berubah: `users=4`, `students=6`,
  `registration_otps=0`, `events=3`, `tickets=1`, `student_activations=3`.
- Berkas: `README.md`, `result.json`, `run-tests-output.txt`, `run-tests.php`,
  serta folder `evidence/`.

## FASE 4 — UI/JS Registrasi OTP

- 58 pemeriksaan end-to-end browser (Chrome DevTools Protocol) = **58/58 LULUS**.
- Mencakup alur bertahap NIM → identitas → password → OTP → selesai, penggunaan
  nama/email dari respons server, email ter-mask, validasi klien, error NIM
  tidak ditemukan/sudah terdaftar, OTP salah/kedaluwarsa, status loading,
  countdown resend 60 detik, resend, pembuatan akun, serta tampilan responsif
  desktop (1440×900) dan mobile (390×844).
- Regresi login Mahasiswa baru, login Panitia, halaman event/tiket Mahasiswa,
  halaman event Panitia, halaman login, dan halaman utama tetap berjalan.
- Panggilan API dari browser tercatat pada `result.json`: lookup `200/404/409`,
  request-otp `200`, resend-otp `200`, verify `422 OTP_INVALID`,
  `422 OTP_EXPIRED`, dan `201`.
- Database utama diverifikasi tidak berubah: `users=4`, `students=6`,
  `registration_otps=0`, `events=3`, `tickets=1`, `student_activations=3`.
- Tidak ada OTP, password, email lengkap, cookie sesi, atau CSRF token di dalam
  berkas bukti.
- Berkas: `README.md`, `result.json`, `run-tests-output.txt`, `run-ui-tests.js`,
  `screenshots/`, dan folder `evidence/`.

## FASE 5 - Audit Keamanan Akhir

- 67 pemeriksaan otomatis: **67/67 LULUS** (sebelum perbaikan: 56/58, 2 temuan
  terkonfirmasi).
- Temuan F-01–F-08 sudah diperbaiki dan diverifikasi ulang:
  - F-01 Login rate limit per IP + identifier (`429` + `Retry-After`).
  - F-02 `Storage/backups/*` diabaikan Git (`.gitkeep` dipertahankan).
  - F-03 `APP_DEBUG` dibaca dari environment, default `false`.
  - F-04 Kredensial database dipindah ke `.env` (`DB_*`).
  - F-05 `SESSION_SECURE` dan HSTS dapat diaktifkan per environment tanpa
    merusak sesi HTTP localhost.
  - F-06 Endpoint registrasi legacy dinonaktifkan (`410`) bila flag mati.
  - F-07 QR tiket dibuat lokal (SVG) tanpa mengirim kode ke pihak ketiga.
  - F-08 Harness Fase 3 melakukan seed data uji otomatis dan idempoten.
- Regresi Fase 3 (**71/71**) dan Fase 4 (**58/58**) tetap LULUS.
- Mencakup CSRF, regenerasi sesi, atribut cookie, otorisasi role API/web,
  klaim tiket/duplikat/kuota, QR verify/check-in/check-in ganda, kepemilikan
  event, stored XSS, SQL injection, paparan file sensitif, dan Composer audit
  (0 advisory).
- Database utama diverifikasi tidak berubah: `users=4`, `students=6`,
  `registration_otps=0`, `events=3`, `tickets=1`, `student_activations=3`.
- Berkas: `README.md`, `result.json`, `run-tests-output.txt`, `run-tests.php`.

## Prinsip Pengujian

1. **Isolasi penuh**: database uji `campus_event_system_test` + salinan
   aplikasi `campus-event-system-test`; bukan database/aplikasi utama.
2. **Snapshot database utama** diambil sebelum dan sesudah setiap pengujian
   dan harus identik.
3. **Bukti tanpa data sensitif**: tidak ada email/nama asli, password, cookie
   sesi, atau CSRF token di dalam berkas bukti.
4. **Cleanup**: database dan folder uji dihapus setelah bukti tersimpan;
   aplikasi utama diverifikasi tetap dapat diakses (HTTP 200).

## Cara Membaca Bukti

- `result.json` memuat ringkasan numerik, daftar kriteria, dan verdict
  `overall_pass`.
- `requests.csv` (TASK 6.9) memuat status dan durasi setiap permintaan.
- `main-db-snapshot.json` membuktikan database utama tidak berubah.
- `README.md` pada tiap folder memuat ringkasan, metodologi, dan tabel kriteria.
