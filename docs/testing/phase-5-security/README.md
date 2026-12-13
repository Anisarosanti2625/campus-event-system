# Fase 5 - Pengujian Akhir & Audit Keamanan

Tanggal: 2026-12-13 (audit ulang setelah perbaikan F-01–F-08)
Status: **LULUS - seluruh temuan audit telah diperbaiki dan diverifikasi ulang**

## Ringkasan

| Item | Hasil |
|---|---|
| Pemeriksaan otomatis Fase 5 | **67** |
| Lulus | **67** |
| Gagal | **0** |
| Regresi Fase 3 | **71/71 LULUS** |
| Regresi Fase 4 | **58/58 LULUS** |
| Composer audit | **0 advisory** |
| Verdict audit | **LULUS - SIAP PUBLIKASI** |

Bukti numerik: [`result.json`](result.json).
Keluaran lengkap: [`run-tests-output.txt`](run-tests-output.txt).
Harness: [`run-tests.php`](run-tests.php).

Audit awal (2026-12-12) menemukan 2 kegagalan otomatis (F-01, F-02) dan 6
temuan konfigurasi/higiene tambahan (F-03–F-08). Seluruh temuan telah
diperbaiki dan diuji ulang; tidak ada temuan tersisa pada cakupan otomatis.

## Perbaikan yang diterapkan (F-01–F-08)

| ID | Perbaikan | Bukti verifikasi |
|---|---|---|
| F-01 | Rate limit login per IP + identifier via `Core/RateLimiter`; respons `429` + `Retry-After`; bucket direset saat login berhasil | "Login dibatasi setelah 10 percobaan gagal" |
| F-02 | `.gitignore` mengabaikan `Storage/backups/*` kecuali `.gitkeep`; dump dipindah ke luar repo | ".gitignore mengabaikan Storage/backups" |
| F-03 | `APP_DEBUG` dibaca dari environment, default `false` | "Debug dibaca dari environment dan tidak hardcoded true" |
| F-04 | Kredensial DB dibaca dari `DB_*` di `.env`; `.env.example` hanya placeholder | "Kredensial database dibaca dari environment" |
| F-05 | `SESSION_SECURE` + HSTS dapat diaktifkan per environment; tidak dipaksa pada HTTP localhost | "Cookie Secure tidak dipaksa...", "HSTS tidak dikirim pada HTTP lokal" |
| F-06 | Endpoint legacy `/api/auth/activation` & `/api/auth/register` mengembalikan `410` bila flag mati (default); data/tabel lama tetap | "Endpoint registrasi legacy dinonaktifkan (410)" |
| F-07 | QR tiket dibuat lokal (SVG) via `chillerlan/php-qrcode`; tidak ada kode tiket ke pihak ketiga; akses dicek per kepemilikan | "QR tiket dibuat lokal sebagai SVG", "QR tiket milik Mahasiswa lain ditolak 404" |
| F-08 | Harness Fase 3 melakukan seed `students` idempoten dan menulis `.env` uji otomatis | Fase 3 71/71 tanpa seed manual |

## Lingkungan pengujian

| Komponen | Keterangan |
|---|---|
| PHP CLI | 8.5.5 (NTS, `C:\xampp\php8\...`) |
| Database uji | `campus_event_system_test` (salinan snapshot database utama) |
| Salinan aplikasi | `C:\xampp\htdocs\campus-event-system-test` |
| Base URL uji | `http://localhost:8080/campus-event-system-test/Public` |
| Mail catcher | Mailpit, SMTP `127.0.0.1:1025`, API `127.0.0.1:8025` |
| Database utama | `campus_event_system` - **tidak diubah** |

Snapshot database utama sebelum dan sesudah seluruh pengujian:

```
users=4, students=6, registration_otps=0, events=3, tickets=1,
student_activations=3
```

Nilai tersebut identik sebelum dan sesudah Fase 3, Fase 4, dan Fase 5.

## Cakupan pemeriksaan otomatis

| Area | Yang diverifikasi | Hasil |
|---|---|---|
| CSRF | Login tanpa token, token salah, token lama setelah rotasi, klaim/check-in/logout tanpa token | LULUS |
| Session | Regenerasi ID saat login, HttpOnly, SameSite=Lax, path cookie | LULUS |
| Login | Kredensial salah, SQL injection, kebocoran `password_hash` | LULUS |
| Rate limit login | 10 percobaan gagal beruntun, `429` + `Retry-After` | LULUS |
| Otorisasi API | Anonim 401, salah role 403 (dua arah) | LULUS |
| Otorisasi web | Redirect anonim ke login, redirect role salah ke dashboard sendiri | LULUS |
| Klaim tiket | Sukses, duplikat 409, kuota habis 409, event tidak ada 404, input invalid 422 | LULUS |
| Integritas kuota | `tickets_issued` = jumlah tiket = 2/2 | LULUS |
| QR tiket | Dibuat lokal sebagai SVG, tanpa layanan pihak ketiga | LULUS |
| Kepemilikan QR | QR tiket Milik Mahasiswa lain ditolak 404 | LULUS |
| QR verify/check-in | Verifikasi, check-in, check-in ganda 409, event salah 409 | LULUS |
| Kepemilikan event | Panitia lain ditolak 404 untuk verify dan check-in | LULUS |
| Check-in oleh Mahasiswa | Ditolak 403 | LULUS |
| Stored XSS | Payload `<script>`/`onerror` di nama dan lokasi event | LULUS (ter-escape) |
| SQL injection | Login, lookup NIM, path ID event, kode tiket | LULUS |
| Paparan file | Log, backup SQL, config, `.env`, `.env.example` via web | LULUS (404/403) |
| Higiene Git | `.gitignore` untuk `.env`, log, cache, session, vendor | LULUS |
| Backup Git | `Storage/backups` diabaikan | LULUS |
| Hardening config | `APP_DEBUG`, `DB_*`, `SESSION_SECURE`, `APP_HSTS` dari environment | LULUS |
| Registrasi legacy | `/api/auth/activation` & `/api/auth/register` mengembalikan `410` | LULUS |
| Cookie/HSTS di HTTP | Cookie tanpa `Secure` dan tanpa HSTS di localhost HTTP | LULUS |
| Database utama | Tidak berubah | LULUS |

## Temuan dan Status Perbaikan

| ID | Tingkat | Temuan (audit awal) | Status |
|---|---|---|---|
| F-01 | Medium | Login tidak memiliki rate limit / lockout | **Diperbaiki & terverifikasi** |
| F-02 | High | Dump database berisi data pribadi tidak diabaikan Git | **Diperbaiki & terverifikasi** |
| F-03 | Medium | `debug = true` hardcoded di konfigurasi | **Diperbaiki & terverifikasi** |
| F-04 | Medium | Kredensial DB hardcoded (`root`/kosong) | **Diperbaiki & terverifikasi** |
| F-05 | Medium | Cookie sesi `Secure = false`, tanpa HSTS | **Diperbaiki & terverifikasi** |
| F-06 | Low | Endpoint/kode aktivasi legacy masih aktif & plaintext | **Dinonaktifkan (data dipertahankan)** |
| F-07 | Low | Kode tiket dikirim ke layanan QR eksternal | **Diperbaiki & terverifikasi** |
| F-08 | Low | Harness Fase 3 bergantung pada seed manual | **Diperbaiki & terverifikasi** |

Rincian perbaikan per temuan:

- **F-01** — `Controllers/Api/AuthController::login` memakai
  `Core/RateLimiter` dengan dua bucket (per IP+identifier dan per IP),
  mengembalikan `429` + `Retry-After`, dan mereset bucket setelah login
  berhasil. Konfigurasi di `Config/auth.php` (`LOGIN_*`).
- **F-02** — `.gitignore` memuat `Storage/backups/*` dan
  `!Storage/backups/.gitkeep`. Dump lama dipindahkan ke lokasi backup di luar
  repo setelah dicek SHA-256; tidak ada dump di dalam working tree.
- **F-03** — `Config/app.php` memakai `Env::bool('APP_DEBUG', false)`.
- **F-04** — `Config/database.php` membaca `DB_*` dari `.env`;
  `.env.example` hanya berisi placeholder.
- **F-05** — `Config/auth.php` memakai `Env::bool('SESSION_SECURE', false)`;
  HSTS diatur `APP_HSTS` dan hanya dikirim saat request HTTPS
  (`Core/Request::isSecure()`). Localhost HTTP tetap berfungsi.
- **F-06** — Endpoint `/api/auth/activation` dan `/api/auth/register`
  mengembalikan `410 LEGACY_REGISTRATION_DISABLED` selama
  `LEGACY_REGISTRATION_ENABLED=0` (default). Tabel `student_activations` dan
  data lama tidak dihapus.
- **F-07** — `Core/QrCode.php` membuat SVG lokal dengan
  `chillerlan/php-qrcode`; route `GET /mahasiswa/tickets/{id}/qr` mengecek
  kepemilikan tiket. Tidak ada kode tiket yang dikirim ke pihak ketiga.
- **F-08** — `docs/testing/phase-3-otp/run-tests.php` melakukan seed
  `students` idempoten, menyiapkan akun Panitia demo, dan menulis `.env` uji
  otomatis.

## HASIL: PASS

- Alur registrasi NIM -> identitas -> password -> OTP -> akun (Fase 3: 71/71).
- UI/JS registrasi bertahap, email ter-mask, countdown/resend (Fase 4: 58/58).
- CSRF pada login, logout, klaim tiket, verifikasi, dan check-in.
- Rate limit login (per IP + identifier) dengan `429` + `Retry-After` (F-01).
- Regenerasi session ID saat login; rotasi CSRF; HttpOnly; SameSite=Lax;
  cookie tanpa `Secure` pada HTTP localhost; tanpa HSTS pada HTTP lokal (F-05).
- Otorisasi API dan web untuk Mahasiswa/Panitia/anonim.
- Klaim tiket: sukses, duplikat, kuota habis, event tidak ada, input invalid.
- Konsistensi `tickets_issued` dan jumlah tiket.
- QR tiket dibuat lokal (SVG) tanpa pihak ketiga + cek kepemilikan (F-07).
- QR verify/check-in, check-in ganda, event salah, kepemilikan event.
- Escape stored XSS pada halaman beranda, daftar event, dan halaman panitia.
- Penolakan SQL injection pada login, lookup, path ID, dan kode tiket.
- File sensitif tidak dapat diakses via web (log/backup/config/.env).
- `.gitignore` mengabaikan `.env` dan `Storage/backups/*` (F-02).
- Konfigurasi (`APP_DEBUG`, `DB_*`, `SESSION_SECURE`, `APP_HSTS`) dari
  environment (F-03/F-04/F-05); endpoint legacy dinonaktifkan `410` (F-06).
- Composer: tidak ada advisory; `composer.json` valid; platform requirement OK.
- Database utama tidak berubah selama seluruh pengujian.

## HASIL: FAIL

Tidak ada. Seluruh temuan F-01–F-08 telah diperbaiki dan diverifikasi ulang
pada 2026-12-13 (67/67 pemeriksaan otomatis LULUS).

## PERLU VERIFIKASI

1. **SMTP nyata**: pengujian hanya memakai Mailpit. Pengiriman via provider
   SMTP asli (TLS/auth/deliverability) belum diverifikasi.
2. **HTTPS produksi**: atribut `Secure` dan HSTS baru diuji tidak aktif pada
   HTTP localhost. Perilaku pada HTTPS nyata (dan `includeSubDomains`) belum
   diuji end-to-end; aktifkan `SESSION_SECURE=1` dan `APP_HSTS=1` saat deploy.
3. **Versi PHP target**: pengujian berjalan di PHP 8.5.5, sedangkan dokumentasi
   menyebut 8.2.12. Perlu matriks CI pada versi target.
4. **Riwayat Git**: repositori sudah diinisialisasi tetapi belum memiliki commit.
   Pemindaian Gitleaks dilakukan pada seluruh berkas yang di-stage (kandidat
   unggahan) dengan `vendor/` dan `.env` dikecualikan; hasil: 0 temuan.
   Jalankan ulang Gitleaks pada riwayat setelah commit pertama.
5. **Lokasi backup produksi**: dump sudah dipindah ke luar repo, tetapi backup
   produksi harus tetap berada di luar webroot dan repositori.
6. **Header keamanan**: `X-Content-Type-Options`, `X-Frame-Options`,
   `Referrer-Policy`, dan HSTS (env-driven) tersedia; CSP belum ditambahkan
   (hardening lanjutan, bukan blocker).
7. **Data pribadi di dokumentasi**: sudah ditinjau. Harness dan screenshot
   Fase 3/4 memakai data sintetis; kolom NIM pada
   `21-mobile-account-exists.png` disamarkan. Tidak ada nama, email, atau NIM
   nyata pada berkas yang akan diunggah.
8. **Akun/percobaan uji**: harness Fase 5 mengosongkan bucket rate limit
   setelah probe brute-force agar cek fungsional berikutnya dapat login;
   perilaku rate limit itu sendiri sudah diverifikasi oleh cek terkait.

## Audit rahasia & data pribadi (final, 2026-12-13)

- `.env` dan `vendor/` diabaikan Git; `.env` tidak terlacak dan `vendor/`
  memiliki 0 berkas terlacak.
- Tiga temuan Gitleaks sebelumnya bukan kredensial asli: password database
  lokal kosong, placeholder `DB_PASSWORD` pada `.env.example`, dan berkas
  kunci contoh bawaan dependency PHPMailer di `vendor/` yang tidak diunggah.
- `.env.example` kini memakai placeholder `DB_PASSWORD=CHANGE_ME` agar tidak
  ditafsirkan sebagai secret oleh pemindai.
- Gitleaks 8.30.1 pada 158 berkas kandidat unggahan: **0 temuan**.
- Log, session, dan backup tidak diunggah; log hanya memuat alamat email uji
  sintetis. Tidak ada dump SQL di `Storage/backups/`.


## Cara menjalankan ulang

```powershell
# Prasyarat: database uji campus_event_system_test + salinan aplikasi
# C:\xampp\htdocs\campus-event-system-test (dengan .env & RewriteBase uji)
# + Mailpit aktif di 127.0.0.1:1025 / 8025.
C:\xampp\php8\php-8.5.5-nts-Win32-vs17-x64\php.exe docs\testing\phase-3-otp\run-tests.php
node docs\testing\phase-4-ui\run-ui-tests.js
C:\xampp\php8\php-8.5.5-nts-Win32-vs17-x64\php.exe docs\testing\phase-5-security\run-tests.php
```

## Catatan

- Perbaikan F-01–F-08 mengubah kode aplikasi dan konfigurasi; skema database
  utama dan datanya tidak diubah.
- Backup pra-perbaikan disimpan di luar repo
  (`C:\xampp\htdocs\campus-event-backups\2026-12-13-pre-fixes\`).
- Harness Fase 5 membuat akun uji `20250001`-`20250003` dan
  `panitia2@test.local` di database uji, lalu membersihkan event/tiket uji.
- Seluruh artefak uji berada di database/aplikasi uji yang terisolasi.
