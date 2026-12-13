# REQUIREMENTS.md

# 1. Informasi Proyek

**Nama Proyek:** Campus Event System  
**Jenis Aplikasi:** Website Pendaftaran Event dan Tiket Kampus  
**Backend:** PHP Native dengan pola MVC  
**Frontend:** HTML, CSS, JavaScript, Bootstrap  
**Database:** MySQL  
**Arsitektur:** 3-Tier Architecture

# 2. Deskripsi Proyek

Campus Event System merupakan website untuk membantu pengelolaan kegiatan kampus, khususnya proses publikasi event, pendaftaran peserta, pembagian tiket elektronik, dan pemeriksaan kehadiran menggunakan QR Code.

Website memiliki dua jenis pengguna, yaitu Mahasiswa dan Panitia. Mahasiswa dapat melihat event dan mengklaim tiket, sedangkan Panitia dapat mengelola event serta melakukan verifikasi tiket peserta.

# 3. Tujuan Sistem

1. Mempermudah mahasiswa menemukan informasi event kampus.
2. Mempermudah proses pendaftaran dan distribusi tiket.
3. Membantu panitia mengelola event dan data peserta.
4. Menggunakan QR Code untuk proses verifikasi kehadiran.
5. Mencegah jumlah tiket yang diterbitkan melebihi kuota event, termasuk ketika banyak mahasiswa mengklaim tiket secara bersamaan.

# 4. Pengguna dan Hak Akses

## 4.1 Mahasiswa

Mahasiswa dapat:
- Melakukan registrasi akun secara mandiri.
- Login dan logout.
- Melihat daftar serta detail event.
- Mencari event.
- Melihat informasi kuota tiket.
- Mengklaim satu tiket untuk setiap event.
- Melihat tiket yang dimiliki melalui halaman Tiket Saya.
- Melihat QR Code dan status check-in tiket.
- Mengelola informasi profil sederhana.

**Ketentuan identitas Mahasiswa:**
- NIM wajib diisi ketika registrasi.
- NIM harus unik dan tidak boleh digunakan oleh akun lain.
- Sistem tidak melakukan validasi NIM terhadap basis data resmi kampus.

## 4.2 Panitia

Panitia dapat:
- Login dan logout.
- Menambahkan event.
- Mengubah informasi event.
- Menghapus event.
- Menentukan kuota tiket.
- Melihat jumlah tiket yang telah diterbitkan.
- Melihat data peserta.
- Memindai QR Code tiket.
- Melakukan verifikasi dan check-in peserta.

**Ketentuan akun Panitia:**
- Akun Panitia dibuat terlebih dahulu melalui database oleh pengelola sistem.
- Panitia tidak melakukan registrasi secara mandiri.
- Akun Panitia tidak memerlukan NIM.

# 5. Ruang Lingkup Sistem

Fitur yang termasuk dalam proyek:

1. Registrasi dan autentikasi pengguna.
2. Pengelolaan hak akses berdasarkan peran.
3. Pengelolaan event oleh Panitia.
4. Pencarian dan penampilan informasi event.
5. Distribusi tiket elektronik berdasarkan kuota.
6. Pembuatan QR Code unik untuk setiap tiket.
7. Penampilan tiket milik Mahasiswa.
8. Verifikasi dan check-in menggunakan QR Code.
9. Pengelolaan data pengguna, event, dan tiket.

Di luar ruang lingkup:
- Pembayaran tiket.
- Integrasi dengan sistem akademik kampus.
- Validasi NIM melalui basis data resmi kampus.
- Registrasi akun Panitia secara publik.
- Integrasi dengan layanan SSO kampus.

# 6. Arsitektur dan Teknologi

Sistem menerapkan **3-Tier Architecture** yang terdiri dari:

1. **Client Application:** Antarmuka website yang digunakan Mahasiswa dan Panitia.
2. **Business Logic:** REST API menggunakan PHP Native dengan pola MVC untuk menangani proses dan aturan bisnis.
3. **Relational Database:** MySQL untuk menyimpan data pengguna, event, dan tiket.

Teknologi yang digunakan:
- PHP Native (MVC).
- HTML, CSS, JavaScript, dan Bootstrap.
- MySQL.
- XAMPP sebagai lingkungan pengembangan lokal.

# 7. Kebutuhan Data

Sistem menggunakan tiga tabel utama:

## 7.1 Users
Menyimpan data akun Mahasiswa dan Panitia, meliputi:
- ID pengguna.
- NIM (khusus Mahasiswa).
- Nama.
- Email.
- Password yang telah di-hash.
- Role pengguna.
- Waktu pembuatan akun.

## 7.2 Events
Menyimpan informasi event, meliputi:
- ID event.
- Nama event.
- Deskripsi.
- Lokasi.
- Tanggal dan waktu.
- Kuota tiket.
- ID Panitia pembuat event.
- Waktu pembuatan event.

## 7.3 Tickets
Menyimpan informasi tiket, meliputi:
- ID tiket.
- ID pengguna.
- ID event.
- Kode tiket unik.
- Status check-in.
- Waktu penerbitan tiket.

# 8. Aturan Bisnis Utama

1. Sistem memiliki dua role, yaitu Mahasiswa dan Panitia.
2. Mahasiswa melakukan registrasi secara mandiri dengan NIM yang wajib dan unik.
3. Akun Panitia telah disediakan sebelumnya dan tidak menggunakan NIM.
4. Hanya pengguna yang sudah login yang dapat mengakses fitur sesuai hak aksesnya.
5. Hanya Panitia yang dapat mengelola event.
6. Hanya Mahasiswa yang dapat mengklaim tiket.
7. Setiap Mahasiswa hanya dapat memiliki satu tiket untuk satu event.
8. Tiket hanya dapat diterbitkan selama kuota masih tersedia.
9. Setiap tiket memiliki kode dan QR Code yang unik.
10. Satu tiket hanya dapat digunakan untuk satu kali check-in.

# 9. Tantangan Teknis: High-Concurrency Ticket Overselling

Sistem harus mampu menangani kondisi ketika banyak Mahasiswa mengklaim tiket pada waktu yang hampir bersamaan.

**Skenario pengujian:**
- Sebuah event memiliki sisa kuota sebanyak 5 tiket.
- Sebanyak 100 Mahasiswa mengirim permintaan klaim tiket hampir bersamaan.
- Sistem hanya boleh menerbitkan maksimal 5 tiket.
- Permintaan lainnya harus ditolak ketika kuota telah habis.

Sistem harus menerapkan database transaction dengan prinsip ACID:

- **Atomicity:** Proses klaim tiket berhasil seluruhnya atau dibatalkan.
- **Consistency:** Jumlah tiket yang diterbitkan tidak boleh melebihi kuota.
- **Isolation:** Permintaan klaim yang berlangsung bersamaan harus ditangani agar tidak menyebabkan overselling.
- **Durability:** Data tiket yang berhasil disimpan harus tetap tersimpan.

Sistem juga harus mencegah satu Mahasiswa memperoleh tiket ganda untuk event yang sama.

# 10. Kriteria Keberhasilan

Proyek dinyatakan berhasil apabila:

1. Mahasiswa dapat melakukan registrasi, login, dan logout.
2. Panitia dapat login menggunakan akun yang telah disediakan.
3. Setiap role hanya dapat mengakses fitur sesuai haknya.
4. Panitia dapat mengelola event dan kuotanya.
5. Mahasiswa dapat melihat event dan mengklaim tiket.
6. Setiap tiket memiliki QR Code unik.
7. Panitia dapat melakukan verifikasi dan check-in tiket.
8. Sistem mampu mencegah tiket ganda dan overselling.
9. Pengujian 100 permintaan klaim dengan sisa kuota 5 menghasilkan maksimal 5 tiket berhasil diterbitkan.
10. Sistem dapat dijalankan dan didemonstrasikan secara lokal.