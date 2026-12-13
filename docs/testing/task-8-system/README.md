# Bukti Pengujian TASK 8 — Pengujian Sistem (End-to-End)

Dokumen ini menyimpan bukti pengujian fungsional sistem Campus Event System
yang dijalankan pada **database dan salinan aplikasi uji terpisah**. Database
utama `campus_event_system` dan aplikasi utama tidak diubah.

Pengujian mencakup seluruh fitur utama sesuai TASKS.md bagian 8. Hasil
konkurensi 100 permintaan / kuota 5 didokumentasikan terpisah di
`docs/testing/task-6.9-concurrency/`.

## Ringkasan Hasil

**Status: LULUS** — 49 dari 49 pemeriksaan lolos (`overall_pass: true`).
- 40 pemeriksaan fungsional (level HTTP/API + halaman web).
- 9 pemeriksaan integritas database.

## Cakupan Pengujian

| Area | Yang diuji | Hasil |
|---|---|---|
| Registrasi & login Mahasiswa | Registrasi 3 akun, login, email duplikat ditolak | LULUS |
| Login Panitia | Login akun Panitia | LULUS |
| Hak akses role | Mahasiswa→API Panitia 403, Panitia→API Mahasiswa 403, anonim 401 | LULUS |
| Pengelolaan event | Tambah, ubah, hapus event; validasi field wajib | LULUS |
| Pencarian & detail event | Daftar event, pencarian kata kunci, detail, event tidak ada 404 | LULUS |
| Klaim tiket | Klaim berhasil, tiket terbit, kode tiket unik | LULUS |
| Pencegahan tiket ganda | Klaim ulang user sama ditolak `TICKET_ALREADY_CLAIMED` | LULUS |
| Pembatasan kuota | Klaim saat kuota habis ditolak `QUOTA_EXHAUSTED` | LULUS |
| QR Code tiket | Halaman Tiket Saya memuat QR berisi kode tiket | LULUS |
| Verifikasi tiket | Verifikasi valid, event salah, kode tidak ada, sudah check-in | LULUS |
| Check-in peserta | Check-in berhasil, status berubah menjadi `checked_in` | LULUS |
| Kondisi gagal | Input tidak valid, CSRF hilang, tanpa login, event salah | LULUS |
| Integritas database | Duplikasi, kode unik, overselling, konsistensi counter | LULUS |
| Klaim bersamaan | 100 request / kuota 5 | LULUS (lihat TASK 6.9) |

## Detail Penting

- **Kuota dihormati**: event kuota 2 hanya menerima 2 tiket; peserta ketiga
  ditolak dengan `409 QUOTA_EXHAUSTED`.
- **Tiket ganda dicegah**: klaim ulang oleh Mahasiswa yang sama ditolak
  `409 TICKET_ALREADY_CLAIMED`.
- **Verifikasi & check-in**: tiket valid → 200 `VALID`; setelah check-in,
  verifikasi ulang → `409 ALREADY_CHECKED_IN`; tiket event lain → `409 WRONG_EVENT`.
- **Event bertiket tidak bisa dihapus** → `409 EVENT_HAS_TICKETS`.
- **Kuota tidak boleh di bawah tiket terbit** → `422 QUOTA_BELOW_ISSUED`.
- **CSRF & role** ditegakkan pada seluruh endpoint yang relevan.
- **Integritas DB**: 2 tiket, 2 user unik, 0 duplikat, kode unik 2/2,
  `tickets_issued=2`, 1 `checked_in` + 1 `issued`, tanpa overselling.

## Environment

| Komponen | Nilai |
|---|---|
| PHP | 8.2.12 (XAMPP) |
| Database | MariaDB 10.4.32 |
| Web server | Apache XAMPP |
| URL aplikasi uji | `http://localhost:8080/campus-event-system-test/Public` |
| Database uji | `campus_event_system_test` |
| Database utama | `campus_event_system` |

## Isolasi

- Aplikasi uji memakai konfigurasi database, `base_url`, session, dan
  `RewriteBase` khusus uji.
- Dibuktikan sebelum uji: aplikasi uji menampilkan data uji, aplikasi utama tidak.
- Snapshot database utama sebelum dan sesudah uji **identik** (`unchanged: true`).

## Isi Folder

| File | Keterangan |
|---|---|
| `README.md` | Dokumen ringkasan ini. |
| `result.json` | Ringkasan 49 pemeriksaan + detail + verdict. |
| `main-db-snapshot.json` | Snapshot database utama sebelum/sesudah uji. |

## Keamanan Data

Bukti **tidak memuat data sensitif**: tanpa email/nama asli, password, cookie
sesi, maupun CSRF token. Hanya berisi status, kode error, jumlah, dan hasil
pemeriksaan.

## Kesimpulan

Seluruh fitur utama Mahasiswa dan Panitia berjalan end-to-end melalui REST API
dan halaman web, dengan kontrol role, CSRF, kuota, duplikasi, verifikasi, dan
check-in yang benar. Integritas database terjaga dan database utama tidak
tersentuh.
