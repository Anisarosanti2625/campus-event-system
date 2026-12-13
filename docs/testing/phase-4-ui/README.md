# Fase 4 — UI/JS Registrasi NIM + OTP Email

Tanggal: 2026-12-13 (diperbarui setelah perbaikan audit F-01–F-08)

## Ringkasan

| Item | Hasil |
|---|---|
| Total pemeriksaan | **58** |
| Lulus | **58** |
| Gagal | **0** |
| Verdict | **LULUS** |

Bukti numerik: [`result.json`](result.json).
Keluaran lengkap: [`run-tests-output.txt`](run-tests-output.txt).
Screenshot: [`screenshots/`](screenshots/).

## Lingkungan pengujian

| Komponen | Keterangan |
|---|---|
| Browser | Google Chrome headless via Chrome DevTools Protocol |
| Viewport desktop | 1440 × 900 |
| Viewport mobile | 390 × 844 (device pixel ratio 2) |
| Database uji | `campus_event_system_test` (salinan database utama) |
| Salinan aplikasi | `C:\xampp\htdocs\campus-event-system-test` |
| Base URL uji | `http://localhost:8080/campus-event-system-test/Public` |
| Mail catcher | Mailpit, SMTP `127.0.0.1:1025`, API `127.0.0.1:8025` |
| Database utama | `campus_event_system` — **tidak diubah** |

Salinan aplikasi uji memakai file `.env` sendiri (nama database uji, `APP_URL`
uji, dan `SESSION_PATH=/campus-event-system-test/`) plus `RewriteBase` sendiri,
sehingga tidak bertabrakan dengan aplikasi utama dan tidak perlu mengubah file
`Config/*.php`. Setelah bukti tersimpan, database dan salinan aplikasi uji
dibersihkan.

## Perubahan UI/JS Fase 4

| Berkas | Perubahan |
|---|---|
| `Views/pages/auth/register.php` | Mengganti form kode aktivasi dengan alur bertahap 5 tahap: NIM → identitas → password → OTP → selesai. Tidak ada input nama/email manual. |
| `Public/assets/js/app.js` | Blok registrasi baru: lookup NIM, tampilkan identitas server, validasi password, request/resend OTP, countdown, verifikasi, dan penanganan kode error. |
| `Public/assets/css/app.css` | Stepper, kartu identitas, input OTP, alert info/sukses, animasi tahap, dan penyesuaian responsif. |

Endpoint yang dipakai UI (kontrak Fase 3, tanpa perubahan backend):

| Tahap | Endpoint | Respons yang ditangani UI |
|---|---|---|
| NIM | `POST /api/auth/registration/lookup` | `200` identitas + email ter-mask; `404 STUDENT_NOT_FOUND`; `409 ACCOUNT_EXISTS` |
| Password | `POST /api/auth/registration/request-otp` | `200` email ter-mask + `expires_in` + `resend_after`; `429 OTP_COOLDOWN` |
| OTP | `POST /api/auth/registration/resend-otp` | `200` OTP baru; `429` cooldown/batas kirim |
| OTP | `POST /api/auth/registration/verify` | `201` akun + redirect `/login`; `422 OTP_INVALID` + sisa percobaan; `422 OTP_EXPIRED`; `429 OTP_ATTEMPTS_EXCEEDED` |

## Cakupan pemeriksaan

1. **Struktur & transisi tahap** — 5 tahap, stepper aktif/complete, hanya satu
   tahap terlihat pada satu waktu.
2. **Penghapusan alur lama** — tidak ada teks/input/tombol kode aktivasi pada
   halaman registrasi.
3. **Sumber data server** — nama, NIM, dan email berasal dari respons
   `lookup`; email ditampilkan ter-mask di tahap identitas, OTP, dan sukses.
4. **Validasi klien** — NIM kosong, konfirmasi password tidak cocok, dan format
   OTP 6 digit.
5. **Error backend** — NIM tidak ditemukan, NIM sudah terdaftar (dengan tautan
   login), OTP salah beserta sisa percobaan, dan OTP kedaluwarsa.
6. **Loading** — tombol menampilkan `Memproses...` dan nonaktif saat request
   lookup berlangsung (diuji dengan latency jaringan 1500 ms).
7. **Countdown resend** — dimulai dari 60 detik, tombol nonaktif, klik saat
   cooldown tidak mengirim email tambahan, lalu tombol aktif setelah 60 detik.
8. **Resend** — mengirim OTP baru, mereset input OTP, dan memulai countdown
   baru; OTP lama tidak dapat dipakai lagi.
9. **Registrasi berhasil** — akun dibuat dari data tabel `students`, role
   `mahasiswa`, redirect ke `/login`, dan halaman sukses hanya menampilkan
   email ter-mask.
10. **Responsif** — screenshot seluruh tahap pada desktop dan mobile; tidak ada
    overflow horizontal pada viewport 390 px.
11. **Regresi login & fitur lain** — login Mahasiswa baru, login Panitia,
    halaman event Mahasiswa, halaman tiket, dan halaman event Panitia.
12. **Isolasi data** — dua akun uji dibuat di database uji; database utama
    identik sebelum/sesudah pengujian (`users=4`, `students=6`,
    `registration_otps=0`, `events=3`, `tickets=1`,
    `student_activations=3`).

## Bukti integrasi UI ↔ backend

`result.json` mencatat setiap panggilan API yang berasal dari browser. Urutan
utama pada skenario desktop:

```text
lookup      404 STUDENT_NOT_FOUND   (NIM tidak ditemukan)
lookup      200                     (identitas server + email ter-mask)
request-otp 200                     (OTP terkirim ke Mailpit)
verify      422 OTP_INVALID         (sisa percobaan: 4)
resend-otp  200                     (OTP baru, countdown ulang)
verify      201                     (akun dibuat, redirect /login)
```

Skenario mobile menambahkan:

```text
lookup      409 ACCOUNT_EXISTS      (NIM sudah terdaftar)
lookup      200                     (identitas server)
request-otp 200                     (OTP terkirim)
verify      422 OTP_EXPIRED         (pesan kedaluwarsa)
resend-otp  200                     (OTP baru)
verify      201                     (akun dibuat)
```

Seluruh respons di atas berasal dari endpoint Fase 3 yang sudah ada; tidak ada
format API baru yang dibuat untuk UI.

## Bukti pendukung

| Berkas | Isi |
|---|---|
| [`result.json`](result.json) | 58 pemeriksaan, ringkasan, panggilan API, daftar screenshot |
| [`run-tests-output.txt`](run-tests-output.txt) | Keluaran PASS/FAIL lengkap |
| [`run-ui-tests.js`](run-ui-tests.js) | Harness browser Chrome CDP |
| [`evidence/test-db-summary.json`](evidence/test-db-summary.json) | Akun uji, status OTP consumed, jumlah tabel |
| [`evidence/main-db-unchanged.txt`](evidence/main-db-unchanged.txt) | Snapshot database utama sebelum/sesudah |
| [`evidence/mailpit-messages.json`](evidence/mailpit-messages.json) | Ringkasan pesan OTP yang tertangkap (penerima ter-mask) |
| [`screenshots/`](screenshots/) | Screenshot desktop dan mobile untuk setiap tahap/error |

Screenshot penting:

| Desktop | Mobile |
|---|---|
| `01-desktop-stage-nim.png` | `20-mobile-stage-nim.png` |
| `05-desktop-identity.png` | `22-mobile-identity.png` |
| `07-desktop-otp-countdown.png` | `24-mobile-otp-countdown.png` |
| `08-desktop-wrong-otp.png` | `25-mobile-otp-expired.png` |
| `11-desktop-success.png` | `26-mobile-success.png` |
| `12-desktop-login-dashboard.png` | `27-mobile-login-dashboard.png` |

## Catatan & temuan

- Countdown diuji dengan waktu nyata (menunggu 60 detik) pada skenario desktop
  dan mobile; label awal terbaca `Kirim ulang dalam 60 dtk`.
- OTP dan password tidak pernah dicetak ke bukti/log pengujian. Respons API
  pada `result.json` hanya menyimpan status, kode, dan field aman (email
  ter-mask).
- Seluruh akun dan NIM yang dipakai harness bersifat sintetis. Nilai NIM pada
  screenshot `21-mobile-account-exists.png` disamarkan agar tidak memuat
  identitas mahasiswa nyata.
- Halaman sukses hanya menampilkan email ter-mask; email lengkap tidak muncul
  di DOM.
- Backend legacy kode aktivasi (`/api/auth/activation`, `/api/auth/register`,
  tabel `student_activations`) tetap dipertahankan datanya, tetapi endpoint-nya
  kini dinonaktifkan secara default (`410`) dan tidak dipakai oleh UI
  registrasi.
- Kredensial SMTP nyata belum tersedia; pengujian memakai Mailpit lokal.
- Tidak ada perubahan pada login, session, role, event, tiket, atau fitur
  Panitia.

## Cara menjalankan ulang

Prasyarat:

1. Apache + MySQL berjalan.
2. Mailpit aktif di `127.0.0.1:1025` dan `127.0.0.1:8025`.
3. Database `campus_event_system_test` dan salinan aplikasi
   `C:\xampp\htdocs\campus-event-system-test` tersedia, dengan `.env` uji:
   - `DB_DATABASE=campus_event_system_test`
   - `APP_URL=http://localhost:8080/campus-event-system-test/Public`
   - `SESSION_PATH=/campus-event-system-test/`
   - `SESSION_SECURE=0` dan `APP_HSTS=0` (HTTP localhost)
   - `RewriteBase` pada `.htaccess` root dan `Public/.htaccess`

Jalankan:

```bat
node docs\testing\phase-4-ui\run-ui-tests.js
```

Harness mereset akun/OTP NIM uji, membersihkan rate-limit dan sesi, menjalankan
seluruh skenario, lalu menulis ulang `result.json`, `run-tests-output.txt`, dan
folder `evidence/`/`screenshots/`. Exit code `0` berarti seluruh pemeriksaan
lulus.

Catatan: harness memakai port DevTools `9334` dan profil Chrome sementara. Bila
sebelumnya ada proses Chrome headless yang tertinggal, hentikan proses tersebut
agar port tidak bentrok; jika tidak, skenario dapat gagal karena koneksi
browser terputus.
