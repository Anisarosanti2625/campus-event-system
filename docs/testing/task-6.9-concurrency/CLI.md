# CLI Uji Konkurensi

CLI ini menjalankan klaim tiket melalui endpoint asli CampusEvent dan
menggunakan koneksi database aplikasi utama (`campus_event_system`). Akun
mahasiswa, akun panitia, dan event uji diberi penanda ID sesi unik. Tiket
hanya dibuat oleh `POST /api/mahasiswa/tickets/claim`; cleanup menghapus data
yang cocok dengan manifest sesi saja.

## Prasyarat

- Jalankan dari root proyek dengan PHP CLI.
- Pastikan ekstensi `curl` dan `pdo_mysql` aktif.
- Pastikan Apache dan database CampusEvent utama sedang berjalan.
- Pastikan `.env` menunjuk ke database `campus_event_system` dan `APP_URL`
  menunjuk ke aplikasi utama.

## Menjalankan

```powershell
php scripts/concurrency_test.php
php scripts/concurrency_test.php --requests=100 --quota=5
php scripts/concurrency_test.php --requests=40 --quota=8 --keep
```

Default adalah 100 klaim bersamaan dan kuota 5. Jumlah request dapat diatur
antara 1 hingga 100 agar tidak melebihi beban paralel yang ditargetkan.
Sebelum menulis ke database,
CLI meminta konfirmasi dengan mengetik tepat:

```text
TULIS TEST DATA KE campus_event_system
```

Tanpa konfirmasi yang cocok, seed dan klaim tidak dijalankan. Secara default
data uji dibersihkan sesudah verifikasi. `--keep` mempertahankan data agar tiket
terlihat di halaman Tiket Saya dan peserta terlihat di halaman Data Peserta
Panitia. Kredensial akun uji (email panitia, NIM pemenang, dan password sesi)
ditampilkan di terminal setelah pengujian; jangan membagikan output tersebut.

## Sesi yang dipertahankan

```powershell
php scripts/concurrency_test.php --list
php scripts/concurrency_test.php --cleanup=ct-YYYYMMDD-HHMMSS-abcdef --dry-run
php scripts/concurrency_test.php --cleanup=ct-YYYYMMDD-HHMMSS-abcdef
```

Cleanup menampilkan rencana penghapusan dan meminta konfirmasi sesi yang
spesifik. Manifest dan evidence disimpan di `Storage/concurrency-tests/`.
Evidence tidak memuat cookie, token CSRF, atau password uji.

## Verifikasi

CLI menyiapkan sesi login dan memvalidasi setiap sesi melalui `/api/auth/me`,
lalu mengirim semua klaim dengan cookie dan token CSRF milik masing-masing
mahasiswa. Sesudah klaim, hasil diperiksa terhadap tabel tiket, counter kuota,
API dan halaman Tiket Saya, QR, API peserta, serta halaman Data Peserta Panitia.
Hasil JSON dan CSV per-request ditulis ke folder sesi evidence.
