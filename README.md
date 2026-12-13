# Campus Event System

Website pendaftaran event dan tiket kampus dengan dua peran pengguna:
**Mahasiswa** (melihat event, mengklaim tiket, melihat QR Code) dan
**Panitia** (mengelola event, memverifikasi tiket, check-in peserta).

Sistem dibangun dengan **PHP Native (MVC) + REST API**, frontend
HTML/CSS/JavaScript/Bootstrap, dan database **MySQL/MariaDB** — menerapkan
**3-Tier Architecture**.

---

## Daftar Isi
- [Fitur](#fitur)
- [Teknologi](#teknologi)
- [Struktur Proyek](#struktur-proyek)
- [Prasyarat](#prasyarat)
- [Instalasi & Menjalankan](#instalasi--menjalankan)
- [Akun Demo](#akun-demo)
- [Konfigurasi](#konfigurasi)
- [Ringkasan REST API](#ringkasan-rest-api)
- [Database & Constraint](#database--constraint)
- [Keamanan Klaim Tiket (Konkurensi)](#keamanan-klaim-tiket-konkurensi)
- [Pengujian & Bukti](#pengujian--bukti)
- [Panduan Demonstrasi](#panduan-demonstrasi)
- [Troubleshooting](#troubleshooting)
- [Dokumentasi Lain](#dokumentasi-lain)

---

## Fitur

### Mahasiswa
- Registrasi mandiri dengan **NIM + OTP email**: masukkan NIM, tinjau
  identitas dari data `students`, buat password, lalu verifikasi kode OTP
  6 digit yang dikirim ke email terdaftar. Email ditampilkan dalam bentuk
  ter-mask, dan tombol kirim ulang memiliki countdown 60 detik.
- Login menggunakan **NIM + password** (tanpa OTP), logout.
- Melihat daftar event, mencari event, dan melihat detail event.
- Melihat informasi kuota dan sisa tiket.
- Mengklaim **satu tiket** per event (aman terhadap permintaan bersamaan).
- Halaman **Tiket Saya**: QR Code unik dan status check-in.
- Halaman profil (read-only).

### Panitia
- Login/logout (akun dibuat oleh pengelola sistem, tanpa NIM).
- Dashboard statistik event.
- Tambah, ubah, dan hapus event (event bertiket tidak dapat dihapus).
- Mengatur kuota tiket (tidak boleh di bawah jumlah tiket terbit).
- Melihat jumlah tiket terbit dan data peserta.
- Verifikasi tiket dan check-in peserta (scan QR atau input kode manual).

---

## Teknologi

| Komponen | Teknologi |
|---|---|
| Frontend | HTML, CSS, JavaScript, Bootstrap (Bootstrap Icons) |
| Backend | PHP Native, pola MVC, REST API |
| Database | MySQL / MariaDB (InnoDB, utf8mb4) |
| Email | PHPMailer 7 via SMTP; Mailpit untuk mail catcher lokal |
| Lingkungan lokal | XAMPP (Apache + PHP + MySQL/MariaDB) |

---

## Struktur Proyek

```
campus-event-system/
├── Config/          # Konfigurasi app, database, auth/session
├── Controllers/     # Controller Web & Api
├── Core/            # Bootstrap, Router, Request/Response, Auth, CSRF, Session, Database
├── Database/
│   ├── migrations/  # Skema tabel (000–006)
│   └── seeds/       # Seed Panitia, event, akun, data induk & aktivasi legacy
├── Middleware/      # Auth, Role, CSRF (web & api)
├── Models/          # User, Student, RegistrationOtp, Event, Ticket
├── Routes/          # web.php (halaman), api.php (REST API)
├── Views/           # Layout dan halaman (mahasiswa, panitia, auth)
├── Public/          # Front controller (index.php) + assets (css/js/img)
├── Storage/         # logs, sessions, cache (di-.gitignore)
├── docs/            # Diagram, dokumentasi, bukti pengujian
├── ARCHITECTURE.md
├── REQUIREMENTS.md
├── RULES.md
└── TASKS.md
```

---

## Prasyarat

- XAMPP (Apache, PHP ≥ 8.1, MySQL/MariaDB).
- Ekstensi PHP: `pdo_mysql`, `mbstring`, `json`.
- Composer 2.x untuk memasang PHPMailer.
- Mailpit (opsional) sebagai mail catcher lokal saat menguji pengiriman email.
- `mod_rewrite` Apache aktif dan `AllowOverride All` untuk folder proyek.

---

## Instalasi & Menjalankan

1. **Salin proyek** ke `C:\xampp\htdocs\campus-event-system`.
2. **Jalankan Apache dan MySQL** dari XAMPP Control Panel.
3. **Buat database dan tabel** (jalankan berurutan):

   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\migrations\000_create_database.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\migrations\001_create_users_table.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\migrations\002_create_events_table.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\migrations\003_create_tickets_table.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\migrations\004_create_student_activations_table.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\migrations\005_create_students_table.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\migrations\006_create_registration_otps_table.sql
   ```

4. **Isi data awal** (opsional, untuk demo):

   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\seeds\001_seed_panitia.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\seeds\002_seed_events.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\seeds\003_seed_demo_accounts.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\seeds\004_seed_student_activations.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < Database\seeds\005_seed_students.sql
   ```

   `005_seed_students.sql` menyediakan data induk mahasiswa yang dipakai alur
   registrasi NIM + OTP. Seed `004_seed_student_activations.sql` dipertahankan
   untuk kompatibilitas backend legacy dan tidak diperlukan oleh UI baru.

5. **Sesuaikan konfigurasi** bila perlu (lihat [Konfigurasi](#konfigurasi)).
6. **Buka aplikasi** di browser:

   ```
   http://localhost:8080/campus-event-system/Public
   ```

   > Jika Apache memakai port 80, gunakan
   > `http://localhost/campus-event-system/Public` dan sesuaikan
   > `base_url` pada `Config/app.php`.

### Dependensi PHP & Email (Development)

```bat
composer install
```

Konfigurasi email dibaca dari environment (`.env`). Salin `.env.example`
menjadi `.env` bila perlu menyesuaikan nilai; default sudah mengarah ke
Mailpit dan tidak memerlukan kredensial.

Jika Mailpit belum terpasang, unduh `mailpit-windows-amd64.zip` dari
[rilis Mailpit](https://github.com/axllent/mailpit/releases) lalu ekstrak ke
`C:\xampp\mailpit`. Jalankan Mailpit untuk menangkap email lokal:

```bat
C:\xampp\mailpit\mailpit.exe --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
```

Buka `http://127.0.0.1:8025` untuk melihat pesan, lalu uji pengiriman:

```bat
php scripts\mail_test.php --to=otp-test@campus.test
```

---

## Akun Demo

Jalankan `Database/seeds/003_seed_demo_accounts.sql` untuk akun Panitia dan
`Database/seeds/005_seed_students.sql` untuk data induk mahasiswa (keduanya
idempotent). `004_seed_student_activations.sql` tetap tersedia untuk
kompatibilitas backend legacy, tetapi tidak dipakai oleh UI registrasi.

### Panitia

| Peran | Email | Password |
|---|---|---|
| Panitia | `panitia@campus.test` | `panitia123` |

### Mahasiswa (registrasi via NIM + OTP)

Akun Mahasiswa **dibuat melalui halaman `/register`**, bukan di-seed langsung.
Masukkan NIM berikut; nama dan email diambil otomatis dari tabel `students`,
lalu tentukan password sendiri dan verifikasi OTP yang dikirim ke email.

| NIM | Nama | Email |
|---|---|---|
| `20240001` | Mahasiswa Demo | `mahasiswa@campus.test` |
| `20240002` | Budi Santoso | `budi.santoso@campus.test` |
| `20240003` | Siti Aminah | `siti.aminah@campus.test` |

Saat pengembangan, jalankan Mailpit dan buka `http://127.0.0.1:8025` untuk
melihat kode OTP. Setelah registrasi berhasil, login Mahasiswa menggunakan
**NIM + password** pada halaman `/login` (kolom "NIM / Email" juga menerima
email Panitia).

> Password disimpan sebagai hash bcrypt. Data mahasiswa di atas hanya untuk
> demo/pengujian lokal; jangan memakainya di lingkungan produksi.

---

## Konfigurasi

| File | Pengaturan utama |
|---|---|
| `Config/app.php` | `base_url`, `timezone`, `debug` |
| `Config/database.php` | host, port, nama database, user, password |
| `Config/auth.php` | nama/path cookie session, aturan password, nama header CSRF, kebijakan OTP & rate limit registrasi |
| `Config/mail.php` | transport SMTP, host/port, pengirim, timeout (nilai dari env) |
| `.env` | Nilai lingkungan/rahasia lokal; tidak di-commit (contoh: `.env.example`) |

Nilai default menyesuaikan XAMPP lokal:

```php
// Config/database.php
'database' => 'campus_event_system',
'username' => 'root',
'password' => '',

// Config/app.php
'base_url' => 'http://localhost:8080/campus-event-system/Public',
```

Session dibatasi pada path proyek (`/campus-event-system/`) agar tidak
bertabrakan dengan proyek lain di XAMPP.

---

## Ringkasan REST API

Semua respons berformat JSON `{ success, message?, data?, code? }`.
Endpoint yang mengubah data memerlukan autentikasi, role yang sesuai, dan
CSRF token (header `X-CSRF-Token`).

### Autentikasi
| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/api/auth/csrf` | Ambil CSRF token |
| POST | `/api/auth/activation` | **Legacy** — validasi NIM + kode aktivasi (`nim`, `activation_code`) |
| POST | `/api/auth/register` | **Legacy** — registrasi dengan kode aktivasi (`nim`, `activation_code`, `password`, `password_confirmation`) |
| POST | `/api/auth/login` | Login (`identifier` = NIM/email, `password`) |
| POST | `/api/auth/logout` | Logout |
| GET | `/api/auth/me` | Data pengguna aktif |

### Registrasi NIM + OTP Email (dipakai UI, CSRF-protected)
| Method | Endpoint | Keterangan |
|---|---|---|
| POST | `/api/auth/registration/lookup` | Cek NIM aktif (`nim`); mengembalikan nama & email ter-mask |
| POST | `/api/auth/registration/request-otp` | Kirim OTP (`nim`, `password`, `password_confirmation`) |
| POST | `/api/auth/registration/resend-otp` | Kirim ulang OTP (`nim`); butuh sesi peminta OTP |
| POST | `/api/auth/registration/verify` | Verifikasi OTP (`nim`, `otp`) lalu buat akun Mahasiswa |

Ketentuan OTP: 6 digit, berlaku 10 menit, maksimal 5 percobaan verifikasi,
cooldown resend 60 detik, dan maksimal 5 pengiriman per jam. Nama/email akun
selalu diambil dari tabel `students`; OTP dan password sementara disimpan
sebagai hash.

### Mahasiswa (role: mahasiswa)
| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/api/mahasiswa/dashboard` | Statistik & ringkasan |
| GET | `/api/mahasiswa/events?q=` | Daftar/pencarian event |
| GET | `/api/mahasiswa/events/{id}` | Detail event |
| POST | `/api/mahasiswa/tickets/claim` | Klaim tiket (`event_id`) |
| GET | `/api/mahasiswa/tickets` | Tiket milik pengguna |

### Panitia (role: panitia)
| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/api/panitia/dashboard` | Statistik dashboard |
| GET | `/api/panitia/events?q=` | Daftar/pencarian event |
| POST | `/api/panitia/events` | Tambah event |
| GET | `/api/panitia/events/{id}` | Detail event |
| PUT/POST | `/api/panitia/events/{id}` | Ubah event |
| DELETE | `/api/panitia/events/{id}` | Hapus event |
| GET | `/api/panitia/events/{id}/participants` | Data peserta |
| POST | `/api/panitia/tickets/verify` | Verifikasi tiket |
| POST | `/api/panitia/tickets/check-in` | Check-in tiket |

---

## Database & Constraint

Tabel utama: **users**, **events**, dan **tickets**, ditambah tabel legacy
**student_activations** (kode aktivasi satu kali, dipertahankan untuk
kompatibilitas). Registrasi baru memakai tabel pendukung **students** (data
induk mahasiswa) dan **registration_otps** (permintaan registrasi yang belum
terverifikasi). Detail relasi dan constraint:
[`docs/database-diagram.md`](docs/database-diagram.md).

> **Status Fase 4 (UI registrasi OTP):** halaman `/register` sudah memakai
> alur NIM + OTP dan terhubung ke endpoint `/api/auth/registration/*`. Tabel
> `students` berisi 6 data (3 akun Mahasiswa existing + 3 data demo) dan
> `registration_otps` kosong pada database utama. Tabel `student_activations`
> serta endpoint kode aktivasi (`/api/auth/activation`, `/api/auth/register`)
> dipertahankan sebagai legacy dan tidak lagi dipakai UI.

Constraint penting:
- `users.email` unik; `users.nim` unik dan wajib untuk Mahasiswa.
- `student_activations.nim`, `email`, dan `activation_code` unik;
  `used_at` menandai kode yang sudah dipakai dan tidak dapat dipakai ulang.
- `students.nim` dan `students.email` unik; satu baris data induk per
  mahasiswa.
- `registration_otps.nim` unik; satu permintaan registrasi aktif per NIM,
  dengan OTP dan password sementara disimpan sebagai hash.
- `tickets.ticket_code` unik.
- `UNIQUE (user_id, event_id)` — mencegah tiket ganda per event.
- Foreign key `RESTRICT` — event bertiket tidak dapat dihapus.
- `CHECK quota >= tickets_issued` — mencegah overselling.

---

## Keamanan Klaim Tiket (Konkurensi)

Proses klaim pada `Models/Ticket.php` menggunakan:
1. **Database transaction** (Atomicity: semua berhasil atau rollback).
2. **`SELECT ... FOR UPDATE`** pada baris event untuk mengunci kuota.
3. Pemeriksaan kuota + duplikasi di dalam transaksi.
4. `INSERT` tiket dan kenaikan `tickets_issued` dalam transaksi yang sama.
5. Constraint `UNIQUE (user_id, event_id)` dan `CHECK` kuota sebagai lapisan terakhir.

Pengujian **100 permintaan klaim bersamaan dengan kuota 5** menghasilkan
**5 berhasil, 95 ditolak kuota, 0 tiket ganda, 0 overselling**. Bukti lengkap:
[`docs/testing/task-6.9-concurrency/`](docs/testing/task-6.9-concurrency/README.md).

---

## Pengujian & Bukti

Bukti pengujian tersimpan permanen di [`docs/testing/`](docs/testing/README.md).

| Pengujian | Hasil |
|---|---|
| TASK 6.9 — 100 klaim paralel, kuota 5 | LULUS: 5 berhasil, 95 ditolak, 0 duplikat, 0 overselling |
| TASK 8 — Pengujian sistem end-to-end | LULUS: 49/49 pemeriksaan |
| TASK 10 — Registrasi kode aktivasi & login NIM | LULUS: 51/51 pemeriksaan |
| FASE 2 — Infrastruktur email (PHPMailer + Mailpit) | LULUS: 1 pesan tertangkap Mailpit |
| FASE 3 — Backend registrasi NIM + OTP email | LULUS: 71/71 pemeriksaan |
| FASE 4 — UI/JS registrasi NIM + OTP (desktop & mobile) | LULUS: 58/58 pemeriksaan |

Pengujian yang mengubah data dijalankan pada database & salinan aplikasi uji
terpisah; database utama diverifikasi identik sebelum/sesudah.

---

## Panduan Demonstrasi

### Sebagai Mahasiswa
1. Pastikan Mailpit berjalan, buka `/register`, masukkan NIM demo (mis.
   `20240001`), lalu tinjau identitas yang tampil. Buat password, ambil kode
   OTP dari `http://127.0.0.1:8025`, dan verifikasi. Setelah itu login dengan
   NIM + password.
2. Buka **Event**, cari event (mis. "Seminar").
3. Buka detail event → klik **Klaim Tiket**.
4. Buka **Tiket Saya** → lihat QR Code dan status.
5. (Opsional) Coba klaim ulang → ditolak "sudah memiliki tiket".

### Sebagai Panitia
1. Login dengan akun demo Panitia.
2. Buka **Dashboard** → lihat statistik.
3. **Kelola Event**: tambah event, atur kuota, ubah, atau hapus event tanpa tiket.
4. Buka **Data Peserta** untuk melihat tiket terbit.
5. Buka **Scan QR** → masukkan kode tiket dari akun Mahasiswa → **Verifikasi** →
   **Check-in**. Verifikasi ulang akan ditolak karena sudah check-in.

> Pemindaian kamera memakai `BarcodeDetector` browser bila tersedia; jika tidak,
> gunakan input kode manual. Gambar QR dibuat melalui `api.qrserver.com`
> (perlu koneksi internet); verifikasi tetap dapat dilakukan dengan kode manual.

---

## Troubleshooting

| Gejala | Penyebab & solusi |
|---|---|
| Halaman 404 / rewrite gagal | Pastikan `mod_rewrite` aktif dan `AllowOverride All`. |
| Gagal koneksi database | Cek `Config/database.php` dan pastikan MySQL berjalan. |
| Login selalu gagal | Pastikan akun demo sudah dibuat; Mahasiswa mendaftar dulu melalui `/register` (NIM + OTP), Panitia menjalankan seed. |
| OTP tidak diterima | Jalankan Mailpit dan pastikan SMTP `127.0.0.1:1025` aktif; buka `http://127.0.0.1:8025` untuk melihat pesan. |
| QR tidak tampil (offline) | `api.qrserver.com` memerlukan internet; gunakan input kode manual. |
| Sesi bentrok dengan proyek lain | Session sudah dibatasi pada path proyek di `Config/auth.php`. |
| URL/aset salah | Sesuaikan `base_url` di `Config/app.php` dengan lokasi proyek. |

---

## Dokumentasi Lain

- [`REQUIREMENTS.md`](REQUIREMENTS.md) — kebutuhan dan kriteria keberhasilan.
- [`ARCHITECTURE.md`](ARCHITECTURE.md) — arsitektur 3-tier dan alur sistem.
- [`docs/database-diagram.md`](docs/database-diagram.md) — ERD dan constraint.
- [`RULES.md`](RULES.md) — aturan bisnis dan konsistensi data.
- [`TASKS.md`](TASKS.md) — daftar tugas pengembangan.
- [`docs/testing/README.md`](docs/testing/README.md) — indeks bukti pengujian.
