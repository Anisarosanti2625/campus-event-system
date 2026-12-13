# TASK 10 — Registrasi Kode Aktivasi & Login NIM

## Ringkasan

| Item | Hasil |
|---|---|
| Total pemeriksaan | **51** |
| Lulus | **51** |
| Gagal | **0** |
| Verdict | **LULUS** |

Bukti numerik: [`result.json`](result.json).

## Lingkungan pengujian

- Database uji terpisah: `campus_event_system_test` (salinan snapshot database utama).
- Salinan aplikasi terpisah: `campus-event-system-test` (base URL dan session path
  disesuaikan agar tidak bertabrakan dengan aplikasi utama).
- Database utama **tidak diubah** oleh pengujian: jumlah `users`, `events`,
  `tickets`, dan baris aktivasi tetap sama, serta seluruh kode aktivasi demo
  tetap `used_at = NULL`.
- Database/aplikasi uji dihapus setelah bukti tersimpan.

## Cakupan pengujian

### Registrasi & kode aktivasi
- Validasi NIM + kode aktivasi yang cocok mengembalikan nama/email.
- NIM tidak dikenal, kode salah, dan kode yang sudah dipakai ditolak `422`.
- Respons penolakan tidak membocorkan nama/email mahasiswa.
- Nama/email diambil dari data server; input `name`/`email`/`role` dari klien
  diabaikan.
- Password < 8 karakter dan konfirmasi tidak cocok ditolak `422`.
- Percobaan gagal tidak menghabiskan kode aktivasi.
- Registrasi berhasil membuat tepat satu akun, menandai `used_at`, dan
  menyimpan password sebagai hash bcrypt yang valid.
- Kode aktivasi tidak dapat dipakai ulang; satu NIM tetap hanya satu akun.
- NIM yang sudah punya akun ditolak meskipun diberi kode aktivasi baru.

### Login & session
- Login Mahasiswa dengan NIM + password berhasil.
- Password salah ditolak `401`.
- Session tersimpan pada cookie dan `/api/auth/me` mengembalikan pengguna aktif.
- Login berbasis email tetap kompatibel.
- Login Panitia dengan email tetap berjalan.
- Pemisahan role: Mahasiswa ditolak `403` di API Panitia, dan sebaliknya.

### Regresi fitur utama
- Daftar/detail event, klaim tiket, dan penolakan klaim ganda tetap berfungsi.
- Halaman Tiket Saya menampilkan kode tiket dan QR Code.
- Verifikasi tiket, check-in, penolakan verifikasi ulang, dan data peserta
  Panitia tetap berfungsi.
- Halaman dashboard, jelajah event, kelola event, dan scan QR dapat dibuka.
- Tidak ada NIM ganda di tabel `users`.

## Cara menjalankan ulang

Gunakan database dan salinan aplikasi uji terpisah seperti di atas, lalu jalankan
skrip pengujian dengan PHP CLI. Jangan menjalankan pengujian mutasi langsung pada
database utama agar kode aktivasi demo tetap dapat digunakan.
