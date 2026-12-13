# TASKS.md

# 1. Persiapan Proyek

- [ ] Menyiapkan lingkungan pengembangan menggunakan XAMPP.
- [ ] Menyiapkan PHP dan MySQL.
- [ ] Membuat folder proyek dengan struktur MVC.
- [ ] Menyiapkan frontend menggunakan HTML, CSS, JavaScript, dan Bootstrap.
- [ ] Menyiapkan backend menggunakan PHP Native dengan pola MVC.
- [ ] Menyiapkan REST API sebagai penghubung Client Application dan Business Logic.
- [ ] Memastikan lingkungan pengembangan dapat berjalan dengan baik.

# 2. Perancangan dan Pembuatan Database

- [ ] Membuat database Campus Event System.
- [ ] Membuat tabel Users.
- [ ] Membuat tabel Events.
- [ ] Membuat tabel Tickets.
- [ ] Menentukan primary key dan foreign key.
- [ ] Mengatur relasi antartabel.
- [ ] Menerapkan NIM wajib dan unik untuk Mahasiswa.
- [ ] Memastikan akun Panitia tidak memerlukan NIM.
- [ ] Menerapkan constraint agar satu Mahasiswa hanya memiliki satu tiket untuk satu event.
- [ ] Membuat koneksi database menggunakan PHP.
- [ ] Menguji koneksi dan operasi database.

# 3. Backend dan Autentikasi

- [ ] Membuat struktur MVC pada backend.
- [ ] Membuat routing untuk REST API.
- [ ] Membuat Model untuk interaksi dengan database.
- [ ] Membuat Controller untuk menangani proses bisnis.
- [ ] Membuat fitur registrasi Mahasiswa.
- [ ] Membuat fitur login dan logout.
- [ ] Menerapkan password hashing.
- [ ] Menerapkan autentikasi pengguna.
- [ ] Menerapkan pemeriksaan role Mahasiswa dan Panitia.
- [ ] Menyiapkan akun Panitia melalui database.
- [ ] Menguji seluruh proses autentikasi dan hak akses.

# 4. Pengembangan Fitur Mahasiswa

- [ ] Membuat halaman utama Mahasiswa.
- [ ] Membuat halaman daftar event.
- [ ] Membuat fitur pencarian event.
- [ ] Membuat halaman detail event.
- [ ] Menampilkan informasi kuota tiket.
- [ ] Membuat fitur klaim tiket.
- [ ] Membuat halaman Tiket Saya.
- [ ] Membuat QR Code unik untuk setiap tiket.
- [ ] Menampilkan status check-in tiket.
- [ ] Membuat halaman profil sederhana.

# 5. Pengembangan Fitur Panitia

- [ ] Membuat halaman dashboard Panitia.
- [ ] Membuat fitur tambah event.
- [ ] Membuat fitur edit event.
- [ ] Membuat fitur hapus event.
- [ ] Membuat fitur pengaturan kuota tiket.
- [ ] Menampilkan jumlah tiket yang telah diterbitkan.
- [ ] Membuat halaman data peserta.
- [ ] Membuat fitur pemindaian QR Code.
- [ ] Membuat fitur verifikasi tiket.
- [ ] Membuat fitur check-in peserta.
- [ ] Menampilkan hasil verifikasi tiket.

# 6. Implementasi Keamanan Klaim Tiket

Tahap ini merupakan bagian teknis utama proyek.

- [ ] Menerapkan database transaction pada proses klaim tiket.
- [ ] Menerapkan pemeriksaan kuota secara aman.
- [ ] Menerapkan pengendalian konkurensi agar permintaan bersamaan tidak menggunakan kuota yang sama.
- [ ] Memastikan proses pemeriksaan kuota dan penerbitan tiket berjalan secara konsisten.
- [ ] Menerapkan rollback apabila proses klaim gagal.
- [ ] Mencegah satu Mahasiswa memperoleh tiket ganda untuk event yang sama.
- [ ] Memastikan jumlah tiket yang diterbitkan tidak melebihi kuota.
- [ ] Menguji proses klaim dengan kondisi kuota hampir habis.

**Skenario pengujian utama:**
- Menyiapkan event dengan sisa kuota 5 tiket.
- Mengirimkan 100 permintaan klaim hampir secara bersamaan.
- Memastikan maksimal 5 permintaan berhasil.
- Memastikan 95 permintaan lainnya ditolak karena kuota habis.
- Memastikan tidak ada tiket ganda.
- Memastikan jumlah tiket tidak melebihi kuota.

# 7. Integrasi Frontend dan Backend

- [ ] Menghubungkan antarmuka Mahasiswa dengan REST API.
- [ ] Menghubungkan antarmuka Panitia dengan REST API.
- [ ] Menghubungkan seluruh formulir dengan backend.
- [ ] Menampilkan respons API pada antarmuka.
- [ ] Memastikan data ditampilkan sesuai kondisi database.
- [ ] Memastikan seluruh fitur dapat digunakan melalui browser.

# 8. Pengujian Sistem

- [ ] Menguji registrasi dan login Mahasiswa.
- [ ] Menguji login Panitia.
- [ ] Menguji pembatasan hak akses berdasarkan role.
- [ ] Menguji pengelolaan event.
- [ ] Menguji pencarian dan detail event.
- [ ] Menguji proses klaim tiket.
- [ ] Menguji pencegahan tiket ganda.
- [ ] Menguji pembatasan kuota tiket.
- [ ] Menguji klaim tiket secara bersamaan.
- [ ] Menguji pembuatan dan pemindaian QR Code.
- [ ] Menguji proses check-in.
- [ ] Menguji penanganan kondisi gagal.
- [ ] Memperbaiki bug yang ditemukan selama pengujian.

# 9. Dokumentasi dan Persiapan Presentasi

- [ ] Merapikan struktur folder dan kode program.
- [ ] Memastikan seluruh fitur berjalan dengan baik.
- [ ] Menyiapkan dokumentasi sistem.
- [ ] Menyiapkan diagram arsitektur.
- [ ] Menyiapkan diagram relasi database.
- [ ] Mendokumentasikan fitur utama.
- [ ] Menyiapkan bukti hasil pengujian.
- [ ] Menyiapkan akun demo Mahasiswa dan Panitia.
- [ ] Menyiapkan demonstrasi aplikasi secara lokal.
- [ ] Memahami alur sistem dan implementasi teknis untuk presentasi.

# 10. Kriteria Penyelesaian

Proyek dianggap selesai apabila:

1. Seluruh fitur utama Mahasiswa dan Panitia berjalan.
2. REST API dan pola MVC diterapkan dengan benar.
3. Database memiliki relasi dan constraint yang sesuai.
4. Proses klaim tiket berjalan dengan aman.
5. Sistem mampu mencegah overselling dalam pengujian konkurensi.
6. QR Code dan check-in berfungsi.
7. Sistem dapat dijalankan dan didemonstrasikan secara lokal.
8. Dokumentasi dan bukti pengujian tersedia.