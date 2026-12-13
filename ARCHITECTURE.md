# ARCHITECTURE.md

# 1. Gambaran Arsitektur Sistem

Campus Event System menggunakan **3-Tier Architecture** yang terdiri dari tiga lapisan utama:

1. **Client Application:** Menampilkan antarmuka website yang digunakan oleh Mahasiswa dan Panitia.
2. **Business Logic:** Menangani proses bisnis melalui REST API menggunakan PHP Native dengan pola MVC.
3. **Relational Database:** Menyimpan dan mengelola data menggunakan MySQL.

Ketiga lapisan tersebut saling terhubung untuk menjalankan seluruh fungsi sistem.

# 2. Teknologi yang Digunakan

| Komponen | Teknologi |
|---|---|
| Frontend | HTML, CSS, JavaScript, Bootstrap |
| Backend | PHP Native dengan pola MVC |
| Komunikasi | REST API |
| Database | MySQL |
| Lingkungan lokal | XAMPP |

# 3. Arsitektur 3-Tier

## 3.1 Client Application

Client Application merupakan lapisan antarmuka yang digunakan oleh dua jenis pengguna.

**Antarmuka Mahasiswa:**
- Halaman registrasi dan login.
- Halaman utama dan daftar event.
- Halaman detail event.
- Halaman Tiket Saya.
- Halaman profil.

**Antarmuka Panitia:**
- Halaman login.
- Dashboard Panitia.
- Halaman pengelolaan event.
- Halaman data peserta.
- Halaman pemindaian dan verifikasi QR Code.

Client Application mengirimkan permintaan ke REST API dan menampilkan hasil respons kepada pengguna.

## 3.2 Business Logic (REST API)

Business Logic merupakan lapisan yang menangani proses dan aturan bisnis menggunakan PHP Native dengan pola MVC.

Pembagian MVC:

- **Model:** Mengelola interaksi dengan database MySQL.
- **View:** Menangani tampilan antarmuka website.
- **Controller:** Menerima permintaan, menjalankan proses bisnis, dan mengembalikan respons.

REST API bertugas menangani:
- Registrasi dan autentikasi pengguna.
- Pemeriksaan hak akses berdasarkan role.
- Pengelolaan data event.
- Pemeriksaan kuota tiket.
- Proses klaim dan penerbitan tiket.
- Pembuatan serta pemeriksaan QR Code.
- Proses check-in peserta.

Seluruh aturan bisnis dan validasi dilakukan pada lapisan ini, bukan hanya pada antarmuka pengguna.

## 3.3 Relational Database

Database menggunakan MySQL untuk menyimpan data utama sistem melalui tabel berikut:

**Users**
- Menyimpan akun Mahasiswa dan Panitia.
- NIM hanya digunakan untuk Mahasiswa.
- Akun Panitia dibuat sebelumnya melalui database.

**Events**
- Menyimpan informasi event dan kuota tiket.
- Menyimpan identitas Panitia yang membuat event.

**Tickets**
- Menyimpan tiket yang berhasil diterbitkan.
- Menghubungkan pengguna dengan event.
- Menyimpan kode tiket unik dan status check-in.

**Students** (Fase 1)
- Menyimpan data induk mahasiswa: NIM, nama, email, program studi, status aktif.
- Menjadi sumber identitas pada registrasi berbasis OTP; terpisah dari akun `users`.
- Dihubungkan ke `users` secara logis melalui NIM.

**Registration OTPs** (Fase 1)
- Menyimpan permintaan registrasi yang belum terverifikasi.
- Menyimpan hash password sementara, hash OTP, masa berlaku, dan penghitung percobaan.
- Satu NIM hanya memiliki satu permintaan aktif; akun dibuat setelah OTP valid.

**Student Activations** (legacy)
- Menyimpan data mahasiswa simulasi dan kode aktivasi satu kali.
- Dipertahankan selama transisi ke registrasi OTP dan belum dihapus.

Relasi antartabel:
- Satu pengguna dapat memiliki banyak tiket.
- Satu event dapat memiliki banyak tiket.
- Satu tiket dimiliki oleh satu pengguna dan terhubung dengan satu event.
- Satu Panitia dapat membuat banyak event.
- Satu akun Mahasiswa berpadanan dengan satu data induk `students` melalui NIM (logis).
- Satu data induk `students` dapat memiliki satu permintaan registrasi OTP aktif (logis).

# 4. Diagram Arsitektur Sistem

```mermaid
flowchart TD
    A[Mahasiswa] --> C[Client Application]
    B[Panitia] --> C

    C --> D[REST API - PHP Native MVC]

    D --> E[Authentication & Authorization]
    D --> F[Event Management]
    D --> G[Ticket Management]
    D --> H[QR Code & Check-in]

    E --> I[(MySQL Database)]
    F --> I
    G --> I
    H --> I

    I --> J[Users]
    I --> K[Events]
    I --> L[Tickets]
    I --> M[Students]
    I --> N[Registration OTPs]
    I --> O[Student Activations - legacy]
```

# 5. Alur Komunikasi Sistem

1. Pengguna membuka website melalui browser.
2. Pengguna melakukan tindakan, seperti login, melihat event, atau mengklaim tiket.
3. Client Application mengirimkan permintaan ke REST API.
4. Controller menerima permintaan dan memproses aturan bisnis.
5. Model berinteraksi dengan database MySQL apabila diperlukan.
6. Database mengembalikan hasil pemrosesan.
7. REST API mengirimkan respons kepada Client Application.
8. Antarmuka menampilkan hasil kepada pengguna.

# 6. Alur Proses Klaim Tiket

Proses klaim tiket merupakan bagian utama yang harus menjaga agar jumlah tiket tidak melebihi kuota.

Tahapan proses:

1. Mahasiswa memilih event dan menekan tombol klaim tiket.
2. Client Application mengirimkan permintaan klaim ke REST API.
3. Sistem memeriksa autentikasi dan memastikan pengguna memiliki role Mahasiswa.
4. Sistem memulai database transaction.
5. Sistem mengunci atau mengamankan proses pembaruan kuota agar permintaan bersamaan tidak menggunakan kuota yang sama.
6. Sistem memeriksa ketersediaan kuota dan memastikan Mahasiswa belum memiliki tiket untuk event tersebut.
7. Jika kuota tersedia dan belum memiliki tiket, sistem membuat data tiket serta kode tiket unik.
8. Sistem menyimpan perubahan kuota dan data tiket dalam satu transaksi.
9. Jika seluruh proses berhasil, transaksi di-commit.
10. Jika terjadi kegagalan, transaksi di-rollback.
11. REST API mengirimkan hasil klaim kepada Client Application.

Dengan mekanisme tersebut, sistem harus memastikan jumlah tiket yang diterbitkan tidak pernah melebihi kuota event.

# 7. Alur Verifikasi dan Check-in

1. Mahasiswa menunjukkan QR Code tiket kepada Panitia.
2. Panitia memindai QR Code menggunakan fitur pemindaian.
3. Sistem mengirimkan kode tiket ke REST API.
4. Sistem memeriksa keberadaan dan keabsahan tiket.
5. Sistem memeriksa status check-in tiket.
6. Jika tiket valid dan belum digunakan, sistem mengubah status menjadi sudah check-in.
7. Jika tiket tidak valid atau sudah digunakan, sistem menolak proses check-in.
8. Sistem menampilkan hasil verifikasi kepada Panitia.

# 8. Keamanan dan Konsistensi Data

Sistem menerapkan beberapa mekanisme untuk menjaga keamanan dan konsistensi data:

- Password disimpan dalam bentuk hash.
- Hak akses dibedakan berdasarkan role pengguna.
- Endpoint REST API dilindungi dengan autentikasi dan pemeriksaan hak akses.
- NIM Mahasiswa harus unik.
- Kode tiket harus unik.
- Setiap Mahasiswa hanya dapat memiliki satu tiket untuk satu event.
- Proses klaim tiket menggunakan database transaction.
- Proses pembaruan kuota harus aman terhadap permintaan bersamaan.
- Check-in hanya dapat dilakukan satu kali untuk setiap tiket.

# 9. Fokus Tantangan Teknis

Tantangan utama sistem adalah **High-Concurrency Ticket Overselling**, yaitu kondisi ketika banyak Mahasiswa mengklaim tiket secara bersamaan sementara kuota hampir habis.

Contoh:
- Sisa kuota event: 5 tiket.
- Permintaan klaim hampir bersamaan: 100 permintaan.
- Hasil yang diharapkan: maksimal 5 tiket berhasil diterbitkan.

Penanganan dilakukan menggunakan database transaction, pengendalian konkurensi, dan pembatasan data melalui constraint database.

Pengujian harus membuktikan bahwa jumlah tiket yang berhasil diterbitkan tidak melebihi kuota, termasuk ketika banyak permintaan diproses secara bersamaan.