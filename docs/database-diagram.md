# Diagram Relasi Database (ERD)

Database: `campus_event_system` (MariaDB 10.4 / MySQL 8, InnoDB, utf8mb4).

## Diagram Relasi

```mermaid
erDiagram
    USERS ||--o{ EVENTS : "membuat (created_by)"
    USERS ||--o{ TICKETS : "memiliki (user_id)"
    EVENTS ||--o{ TICKETS : "menerbitkan (event_id)"
    USERS |o--o| STUDENTS : "padanan NIM (logis)"
    STUDENTS |o--o| REGISTRATION_OTPS : "pending registrasi (logis)"
    STUDENT_ACTIVATIONS ||..o| USERS : "NIM tervalidasi (legacy, logis)"

    USERS {
        BIGINT id PK
        VARCHAR nim "NULL untuk Panitia, unik untuk Mahasiswa"
        VARCHAR name
        VARCHAR email "unik"
        VARCHAR password_hash "bcrypt"
        ENUM role "mahasiswa | panitia"
        DATETIME created_at
        DATETIME updated_at
    }

    EVENTS {
        BIGINT id PK
        BIGINT created_by FK "users.id"
        VARCHAR name
        TEXT description
        VARCHAR location
        DATETIME starts_at
        DATETIME ends_at "NULL diperbolehkan"
        INT quota
        INT tickets_issued "counter tiket terbit"
        DATETIME created_at
        DATETIME updated_at
    }

    TICKETS {
        BIGINT id PK
        BIGINT user_id FK "users.id"
        BIGINT event_id FK "events.id"
        VARCHAR ticket_code "unik"
        ENUM status "issued | checked_in"
        DATETIME issued_at
        DATETIME checked_in_at "NULL sampai check-in"
    }

    STUDENT_ACTIVATIONS {
        BIGINT id PK
        VARCHAR nim "unik"
        VARCHAR name
        VARCHAR email "unik"
        VARCHAR activation_code "unik, satu kali pakai"
        DATETIME used_at "NULL sampai registrasi berhasil"
        DATETIME created_at
        DATETIME updated_at
    }

    STUDENTS {
        BIGINT id PK
        VARCHAR nim "unik"
        VARCHAR name
        VARCHAR email "unik"
        VARCHAR study_program "NULL diperbolehkan"
        TINYINT is_active "1 = aktif"
        DATETIME created_at
        DATETIME updated_at
    }

    REGISTRATION_OTPS {
        BIGINT id PK
        VARCHAR nim "unik, satu pending per NIM"
        VARCHAR email "tujuan OTP"
        VARCHAR password_hash "hash sementara"
        VARCHAR otp_hash "OTP di-hash"
        VARCHAR verify_token_hash "pengikat verifikasi"
        TINYINT attempts
        TINYINT max_attempts
        SMALLINT sent_count
        DATETIME sent_window_start
        DATETIME last_sent_at
        DATETIME expires_at
        DATETIME consumed_at "NULL sampai terverifikasi"
        VARCHAR request_ip
        DATETIME created_at
        DATETIME updated_at
    }
```

## Constraint dan Aturan Integritas

| Objek | Jenis | Keterangan |
|---|---|---|
| `users.email` | UNIQUE | Satu email untuk satu akun. |
| `users.nim` | UNIQUE | NIM unik; wajib untuk Mahasiswa, `NULL` untuk Panitia. |
| `users` CHECK `chk_users_nim_role` | CHECK | Mahasiswa wajib punya NIM; Panitia wajib `NULL`. |
| `student_activations.nim` | UNIQUE | Satu data mahasiswa simulasi per NIM. |
| `student_activations.email` | UNIQUE | Satu data mahasiswa simulasi per email. |
| `student_activations.activation_code` | UNIQUE | Kode aktivasi unik dan satu kali pakai. |
| `student_activations.used_at` | NULLABLE | Diisi saat registrasi berhasil; kode tidak dapat dipakai ulang. |
| `students.nim` | UNIQUE | Satu data induk untuk setiap NIM. |
| `students.email` | UNIQUE | Satu data induk untuk setiap email. |
| `registration_otps.nim` | UNIQUE | Satu permintaan registrasi aktif per NIM; permintaan ulang memperbarui baris yang sama. |
| `registration_otps.expires_at` | INDEX | Mempercepat pembersihan OTP kedaluwarsa. |
| `registration_otps.consumed_at` | NULLABLE | Diisi setelah OTP terverifikasi dan akun `users` berhasil dibuat. |
| `tickets.ticket_code` | UNIQUE | Setiap tiket memiliki kode unik. |
| `tickets (user_id, event_id)` | UNIQUE | Satu Mahasiswa hanya satu tiket per event. |
| `events.created_by` | FK → `users.id` | Menunjuk Panitia pembuat event. |
| `tickets.user_id` | FK → `users.id` (`ON DELETE RESTRICT`) | Tiket tidak boleh yatim. |
| `tickets.event_id` | FK → `events.id` (`ON DELETE RESTRICT`) | Event bertiket tidak dapat dihapus. |
| `events.quota` | CHECK | `quota >= tickets_issued` (tidak overselling). |

## Catatan Desain

- **Konsistensi kuota** dijaga tiga lapis: transaksi database, `SELECT ... FOR UPDATE`
  pada baris event, serta constraint `uq_tickets_user_event` dan `CHECK` kuota.
- **Counter `tickets_issued`** dinaikkan dalam transaksi yang sama dengan
  `INSERT` tiket, sehingga konsisten dengan jumlah tiket nyata.
- **Check-in** hanya dapat dilakukan sekali karena status berubah dari
  `issued` menjadi `checked_in` secara atomik.
- **Registrasi Mahasiswa** memvalidasi NIM + kode aktivasi dari
  `student_activations`; nama/email akun diambil dari tabel tersebut, bukan
  dari input klien. Penggunaan kode dan pembuatan akun dilakukan dalam satu
  transaksi dengan penguncian baris.
- **Pemisahan data induk dan akun (Fase 1)** — `students` menyimpan identitas
  resmi mahasiswa (NIM, nama, email), sedangkan `users` tetap menyimpan
  kredensial login dan role. Relasi keduanya bersifat logis melalui NIM; tidak
  ada foreign key baru dan tabel `users` tidak diubah. Tabel `students` sudah
  berisi 6 baris (3 akun Mahasiswa existing + 3 data demo), sedangkan
  `registration_otps` masih kosong dan belum dipakai kode aplikasi.
- **Transisi registrasi** — alur registrasi yang berjalan saat ini **masih**
  memakai kode aktivasi dari `student_activations`. Tabel `student_activations`
  dipertahankan sebagai data legacy sampai alur OTP (Fase 3) selesai diuji;
  verifikasi OTP nantinya memakai `registration_otps` dan membuat akun
  `users` hanya setelah OTP valid, dengan `students` sebagai sumber nama/email.

Diagram arsitektur 3-tier tersedia di [`ARCHITECTURE.md`](../ARCHITECTURE.md).
