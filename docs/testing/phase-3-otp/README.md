# Fase 3 — Backend Registrasi NIM + OTP Email

Tanggal: 2026-12-13 (diperbarui setelah perbaikan audit F-01–F-08)

## Ringkasan

| Item | Hasil |
|---|---|
| Total pemeriksaan | **71** |
| Lulus | **71** |
| Gagal | **0** |
| Verdict | **LULUS** |

Bukti numerik: [`result.json`](result.json).
Keluaran lengkap: [`run-tests-output.txt`](run-tests-output.txt).

## Lingkungan pengujian

| Komponen | Keterangan |
|---|---|
| PHP CLI | 8.5.5 (NTS, `C:\xampp\php8\...`) |
| Database uji | `campus_event_system_test` (salinan snapshot database utama) |
| Salinan aplikasi | `C:\xampp\htdocs\campus-event-system-test` |
| Base URL uji | `http://localhost:8080/campus-event-system-test/Public` |
| Mail catcher | Mailpit 1.35.0, SMTP `127.0.0.1:1025`, UI `127.0.0.1:8025` |
| Database utama | `campus_event_system` — **tidak diubah** |

Database dan salinan aplikasi uji memakai konfigurasi sendiri melalui file
`.env` terpisah (nama database `campus_event_system_test`, `APP_URL` uji, dan
`SESSION_PATH=/campus-event-system-test/`) sehingga tidak bertabrakan dengan
aplikasi utama. Setelah bukti tersimpan, keduanya dihapus.

Harness kini **self-contained** (F-08): sebelum menjalankan skenario, harness
secara idempoten menambahkan data `students` yang dibutuhkan dan menulis
`.env` aplikasi uji. Tidak diperlukan lagi langkah seed SQL manual.

## Cakupan implementasi backend

| Berkas | Peran |
|---|---|
| `Core/RateLimiter.php` | Rate limiter fixed-window berbasis file; key di-hash, fail-open bila storage bermasalah |
| `Models/Student.php` | Lookup mahasiswa aktif berdasarkan NIM, dengan opsi `FOR UPDATE` |
| `Models/RegistrationOtp.php` | Siklus OTP: kirim, resend, verifikasi, pembuatan akun dalam transaksi + row lock |
| `Controllers/Api/RegistrationController.php` | Endpoint lookup, request-otp, resend-otp, verify; email selalu dari tabel `students` |
| `Config/auth.php` | Kebijakan OTP dan rate limit registrasi |
| `Routes/api.php` | Empat route `/api/auth/registration/*` dengan `CsrfMiddleware` |

Karakteristik keamanan:

- Nama dan email **selalu** diambil dari tabel `students`; nilai dari client
  (`name`, `email`, `role`) diabaikan.
- OTP 6 digit angka, berlaku 10 menit, maksimal 5 percobaan verifikasi,
  cooldown resend 60 detik, dan maksimal 5 pengiriman per jam.
- OTP, password sementara, dan verify token disimpan sebagai hash.
- Verify token mentah hanya berada di session browser peminta OTP.
- Verifikasi dan pembuatan akun memakai transaksi database dan
  `SELECT ... FOR UPDATE`; satu NIM hanya menghasilkan satu akun.
- OTP tidak pernah dikembalikan pada respons API maupun ditulis ke log.
- Email plaintext tidak dikembalikan; API hanya mengembalikan email ter-mask.
- Kegagalan pengiriman email membatalkan baris OTP (tidak ada akun/OTP
  menggantung).
- Timestamp OTP ditulis sebagai UTC agar tidak terpengaruh zona waktu
  MariaDB/PHP yang berbeda.

## Skenario yang diuji

1. CSRF: POST tanpa token dan token salah ditolak 403.
2. Lookup NIM valid, tidak ditemukan, tidak aktif, sudah terdaftar, dan email
   yang sudah dipakai akun lain.
3. Validasi password (panjang minimum/maksimum, konfirmasi tidak cocok) tanpa
   membuat baris OTP atau mengirim email.
4. Permintaan OTP valid: baris OTP ter-hash, TTL 10 menit, email terkirim,
   respons tanpa OTP/password/email plaintext, belum ada akun dibuat.
5. Verifikasi OTP benar: akun dibuat dari data `students`, role `mahasiswa`,
   password ter-hash, OTP ditandai consumed, redirect ke `/login`, tanpa
   auto-login, dan akun dapat login.
6. Lookup/permintaan OTP ulang untuk NIM terdaftar ditolak; registrasi ganda
   tidak menambah akun.
7. Verify token binding: verifikasi dari browser lain ditolak; browser asal
   berhasil; OTP tidak dapat dipakai ulang.
8. OTP kedaluwarsa ditolak tanpa membuat akun.
9. Batas percobaan: empat OTP salah menampilkan sisa percobaan yang benar,
   percobaan kelima mengunci, OTP benar tetap ditolak, dan tidak ada akun.
10. Resend: cooldown menolak tanpa mengganti OTP/menambah hitungan; setelah
    cooldown resend berhasil mengganti OTP, mereset percobaan, dan OTP lama
    tidak valid.
11. Batas kirim per jam menolak resend dan permintaan OTP baru tanpa mengirim
    email tambahan.
12. Kegagalan email (SMTP port salah) menghasilkan 502 generik, tanpa baris
    OTP dan tanpa akun; setelah konfigurasi dipulihkan pengiriman berhasil.
13. Konkurensi: dua proses verifikasi bersamaan menghasilkan tepat satu
    `created` dan satu `consumed`, dengan satu akun di database.
14. Guard input/sesi: format OTP bukan 6 digit ditolak; verifikasi/resend tanpa
    sesi permintaan OTP ditolak 403.
15. Rate limit lookup per IP.
16. Pemindaian kebocoran: tidak ada OTP pada seluruh respons API maupun log
    aplikasi; tidak ada password plaintext pada log.

## Bukti pendukung

| Berkas | Isi |
|---|---|
| [`result.json`](result.json) | Ringkasan 71 pemeriksaan + verdict |
| [`run-tests-output.txt`](run-tests-output.txt) | Keluaran PASS/FAIL lengkap |
| [`run-tests.php`](run-tests.php) | Harness pengujian end-to-end |
| [`evidence/test-db-summary.json`](evidence/test-db-summary.json) | Kondisi akhir database uji (akun & baris OTP) |
| [`evidence/mailpit-messages.json`](evidence/mailpit-messages.json) | Pesan terakhir yang tertangkap Mailpit |
| [`evidence/main-db-unchanged.txt`](evidence/main-db-unchanged.txt) | Bukti database utama tidak berubah |

## Catatan & temuan

- Kredensial SMTP nyata belum tersedia. Pengujian memakai Mailpit lokal;
  konfigurasi SMTP produksi diisi melalui `.env` dan tidak di-commit.
- Tidak ada migrasi baru pada fase ini. Skema `students` dan
  `registration_otps` dari Fase 1 sudah memadai.
- Alur registrasi lama berbasis kode aktivasi (`/api/auth/activation` dan
  `/api/auth/register`) sekarang **dinonaktifkan secara default** dan
  mengembalikan `410 LEGACY_REGISTRATION_DISABLED` (F-06). Tabel lama
  (`student_activations`) dan datanya tetap dipertahankan; alur aktif adalah
  NIM + OTP email.
- Seed data uji dilakukan di dalam harness secara idempoten (F-08), sehingga
  hasil dapat direproduksi tanpa langkah manual.
- Endpoint OTP sudah aktif di backend, tetapi UI pendaftaran belum diubah.
  Penyesuaian UI/JS adalah lingkup Fase 4.
- Email pada UI/API ditampilkan ter-mask; pengguna tidak dapat melihat alamat
  lengkap dari respons registrasi.

## Cara menjalankan ulang

Prasyarat: Apache + MySQL berjalan, Mailpit aktif di `127.0.0.1:1025`, database
uji `campus_event_system_test` dan salinan aplikasi uji tersedia. Harness
menyiapkan data `students` dan `.env` aplikasi uji secara otomatis.

```bat
C:\xampp\php8\php-8.5.5-nts-Win32-vs17-x64\php.exe docs\testing\phase-3-otp\run-tests.php
```

Harness menulis ulang `result.json` dan keluar dengan kode `0` bila seluruh
pemeriksaan lulus.
