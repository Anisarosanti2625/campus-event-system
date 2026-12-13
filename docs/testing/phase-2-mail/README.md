# Fase 2 — Infrastruktur Email (Mailpit)

Tanggal: 2026-12-12

## Lingkungan

| Komponen | Versi / keterangan |
|---|---|
| PHP CLI | 8.2.12 (`C:\xampp\php\php.exe`) |
| Composer | 2.9.7 |
| PHPMailer | 7.5.0 (Composer, `vendor/`) |
| Mailpit | 1.35.0 (Windows amd64, `C:\xampp\mailpit\mailpit.exe`) |
| SMTP | `127.0.0.1:1025` (tanpa autentikasi, khusus lokal) |
| Web UI Mailpit | `http://127.0.0.1:8025` |

## Tujuan

Memastikan layanan `App\Core\Mailer` dapat mengirim email melalui konfigurasi
SMTP yang dibaca dari environment, tanpa kredensial di source code, dan tanpa
mengirim ke alamat email sungguhan.

## Perintah Pengujian

```bat
C:\xampp\mailpit\mailpit.exe --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
C:\xampp\php\php.exe scripts\mail_test.php --to=otp-test@campus.test
```

## Hasil

| Item | Hasil |
|---|---|
| Exit code | **0** |
| Status | **TERKIRIM** |
| Pesan diterima Mailpit | **1** |
| Subject | `[CampusEvent] Uji Email - 2026-12-12 15:25:54` |
| From | `no-reply@campus.test` (Campus Event System) |
| To | `otp-test@campus.test` |
| Message ID (Mailpit) | `4v7YInGeAKxXaMLN9B5RAX` |

Bukti mentah:

- [`mail-test-output.txt`](mail-test-output.txt)
- [`mailpit-messages.json`](mailpit-messages.json)
- [`mailpit-info.json`](mailpit-info.json)

## Catatan

- Kredensial SMTP nyata **belum diisi** dan tidak diuji. Default konfigurasi
  hanya mengarah ke Mailpit lokal.
- `MAIL_USERNAME`/`MAIL_PASSWORD` kosong; Mailpit menerima koneksi tanpa
  autentikasi. Untuk SMTP nyata, isi nilai di `.env` (tidak di-commit).
- Pengujian ini tidak menyentuh database, alur registrasi, login, atau OTP.
