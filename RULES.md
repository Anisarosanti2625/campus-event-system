# RULES.md

# 1. Tujuan Dokumen

Dokumen ini berisi aturan bisnis, ketentuan akses, validasi, dan konsistensi data yang wajib diterapkan dalam Campus Event System.

Seluruh proses sistem harus mengikuti aturan yang telah ditentukan dalam dokumen ini.

# 2. Aturan Akun dan Hak Akses

## 2.1 Mahasiswa
1. Mahasiswa dapat melakukan registrasi akun secara mandiri.
2. NIM wajib diisi dan harus unik.
3. NIM tidak boleh digunakan oleh akun lain.
4. Mahasiswa harus login untuk mengklaim tiket.
5. Mahasiswa hanya dapat mengakses fitur yang diperuntukkan bagi Mahasiswa.
6. Mahasiswa tidak diperbolehkan mengakses fitur pengelolaan event milik Panitia.

## 2.2 Panitia
1. Akun Panitia dibuat sebelumnya melalui database.
2. Panitia tidak dapat melakukan registrasi secara mandiri.
3. Akun Panitia tidak memerlukan NIM.
4. Panitia harus login untuk mengakses dashboard.
5. Panitia hanya dapat mengakses fitur pengelolaan event dan verifikasi tiket.
6. Panitia tidak diperbolehkan mengakses fitur yang khusus diperuntukkan bagi Mahasiswa.

## 2.3 Aturan Autentikasi
1. Email tidak boleh digunakan oleh lebih dari satu akun.
2. Password harus disimpan dalam bentuk hash.
3. Pengguna harus login sebelum mengakses fitur yang memerlukan autentikasi.
4. Sistem harus memeriksa role sebelum menjalankan setiap fitur yang dibatasi berdasarkan hak akses.
5. Pengguna yang tidak memiliki hak akses harus ditolak oleh sistem.

# 3. Aturan Pengelolaan Event

1. Hanya Panitia yang dapat menambahkan event.
2. Hanya Panitia yang dapat mengubah informasi event.
3. Hanya Panitia yang dapat menghapus event.
4. Setiap event harus memiliki nama, deskripsi, lokasi, tanggal, waktu, dan kuota.
5. Kuota tiket harus berupa bilangan bulat dan tidak boleh bernilai negatif.
6. Panitia dapat melihat jumlah tiket yang telah diterbitkan.
7. Informasi kuota yang ditampilkan kepada Mahasiswa harus mencerminkan kondisi terbaru berdasarkan data sistem.

# 4. Aturan Klaim Tiket

1. Hanya Mahasiswa yang sudah login yang dapat mengklaim tiket.
2. Mahasiswa hanya dapat mengklaim tiket untuk event yang tersedia.
3. Satu Mahasiswa hanya boleh memiliki satu tiket untuk satu event.
4. Tiket hanya dapat diterbitkan apabila kuota masih tersedia.
5. Setiap tiket yang berhasil diterbitkan harus memiliki kode tiket unik.
6. Data tiket harus tersimpan di database.
7. Jika kuota telah habis, sistem harus menolak permintaan klaim.
8. Sistem tidak boleh menerbitkan tiket melebihi kuota yang ditentukan.

# 5. Aturan High-Concurrency Ticket Overselling

Sistem harus mampu menangani permintaan klaim tiket yang terjadi secara bersamaan tanpa menyebabkan jumlah tiket melebihi kuota.

## 5.1 Skenario

Sebuah event memiliki sisa kuota sebanyak 5 tiket. Pada waktu yang hampir bersamaan, 100 Mahasiswa mengirimkan permintaan klaim tiket.

Hasil yang diharapkan:
- Maksimal 5 permintaan berhasil.
- Permintaan lainnya ditolak ketika kuota habis.
- Tidak ada tiket yang diterbitkan melebihi kuota.
- Tidak ada Mahasiswa yang memperoleh tiket ganda untuk event yang sama.

## 5.2 Penerapan ACID

**Atomicity**
- Proses klaim tiket harus berhasil seluruhnya atau dibatalkan seluruhnya.
- Jika terjadi kegagalan dalam proses, perubahan harus di-rollback.

**Consistency**
- Jumlah tiket yang diterbitkan tidak boleh melebihi kuota.
- Aturan satu tiket per Mahasiswa untuk setiap event harus tetap berlaku.

**Isolation**
- Permintaan klaim yang berlangsung bersamaan harus dikendalikan agar tidak menggunakan kuota yang sama.
- Proses pembaruan kuota harus aman dari konflik transaksi.

**Durability**
- Tiket yang berhasil diterbitkan dan di-commit harus tetap tersimpan di database.

## 5.3 Ketentuan Implementasi

1. Proses klaim tiket harus menggunakan database transaction.
2. Pemeriksaan kuota dan penerbitan tiket harus dilakukan dalam mekanisme transaksi yang aman.
3. Sistem harus menerapkan pengendalian konkurensi pada data kuota.
4. Database harus mencegah tiket ganda untuk kombinasi pengguna dan event yang sama.
5. Jika proses gagal, sistem harus membatalkan perubahan transaksi.
6. Sistem harus melakukan pengujian menggunakan permintaan klaim secara bersamaan.

# 6. Aturan QR Code dan Check-in

1. Setiap tiket harus memiliki QR Code yang unik.
2. QR Code harus terhubung dengan data tiket yang tersimpan di database.
3. Panitia dapat melakukan pemindaian QR Code untuk memverifikasi tiket.
4. Sistem harus memeriksa keabsahan tiket sebelum check-in.
5. Tiket yang tidak ditemukan atau tidak valid harus ditolak.
6. Tiket yang sudah check-in tidak boleh digunakan kembali.
7. Status tiket harus berubah menjadi sudah check-in setelah verifikasi berhasil.
8. Mahasiswa dapat melihat status check-in melalui halaman Tiket Saya.

# 7. Aturan Integritas Data

1. Setiap tabel harus memiliki primary key.
2. Relasi antartabel harus menggunakan foreign key yang sesuai.
3. Setiap tiket harus terhubung dengan satu pengguna dan satu event.
4. NIM Mahasiswa harus unik.
5. Email pengguna harus unik.
6. Kode tiket harus unik.
7. Kombinasi user_id dan event_id pada tabel Tickets harus unik.
8. Data yang saling berhubungan harus dijaga konsistensinya.
9. Perubahan data yang berkaitan dengan proses klaim tiket harus mengikuti mekanisme transaksi.

# 8. Penanganan Kondisi Gagal

| Kondisi | Tindakan Sistem |
|---|---|
| Email sudah digunakan | Registrasi ditolak |
| NIM sudah digunakan | Registrasi ditolak |
| Login gagal | Menampilkan pesan kesalahan |
| Pengguna tidak memiliki hak akses | Akses ditolak |
| Kuota tiket habis | Klaim tiket ditolak |
| Mahasiswa sudah memiliki tiket | Klaim tiket ditolak |
| Proses transaksi gagal | Melakukan rollback |
| QR Code tidak valid | Verifikasi ditolak |
| Tiket sudah check-in | Check-in ditolak |

# 9. Prinsip Utama Sistem

Campus Event System harus selalu menerapkan prinsip berikut:

1. Hak akses pengguna harus sesuai dengan role.
2. Data pengguna, event, dan tiket harus konsisten.
3. Kuota tiket tidak boleh terlampaui.
4. Setiap Mahasiswa hanya boleh memiliki satu tiket untuk satu event.
5. Setiap tiket hanya dapat digunakan untuk satu kali check-in.
6. Seluruh proses penting harus divalidasi pada sisi backend.
7. Database menjadi sumber utama kebenaran data sistem.