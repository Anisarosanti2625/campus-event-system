# Bukti Pengujian TASK 6.9 — Klaim Tiket Bersamaan (Konkurensi)

Dokumen ini menyimpan bukti pengujian skenario utama keamanan klaim tiket:
**100 permintaan klaim hampir bersamaan dengan sisa kuota 5**. Bukti dipakai
kembali pada TASK 8 (Pengujian Sistem) dan TASK 9 (Dokumentasi dan Presentasi).

Pengujian terbaru dijalankan pada **2026-12-13**. Bukti pengujian sebelumnya
(2026-12-11) tidak ditimpa; salinannya disimpan di `archive/2026-12-11/`.

## Ringkasan Hasil

**Status: LULUS** — seluruh kriteria terpenuhi (`overall_pass: true`).

| Metrik | Nilai |
|---|---|
| Total permintaan klaim | 100 |
| Permintaan berhasil | **5** |
| Ditolak karena kuota habis (`QUOTA_EXHAUSTED`) | **95** |
| Ditolak karena duplikat (`TICKET_ALREADY_CLAIMED`) | 0 |
| Respons tak terduga (mis. 500 / 401) | **0** |
| Puncak permintaan bersamaan (`max_in_flight`) | **100** |
| Total waktu fase klaim | 7.230 ms |
| Latensi (min / avg / p50 / p95 / max) | 974,35 / 6159,11 / 6144,69 / 7099,13 / 7142,40 ms |
| Waktu penyiapan 100 sesi login (tidak diukur) | 39.196 ms |

Catatan: `duplicate_rejected = 0` wajar karena 100 permintaan memakai
**100 Mahasiswa berbeda** (bukan user yang sama). Uji duplikasi dilakukan
terpisah melalui klaim ulang oleh 5 pemenang (lihat di bawah).

## Kriteria Kelulusan

| Kriteria | Ekspektasi | Aktual | Hasil |
|---|---|---|---|
| Jumlah permintaan | 100 | 100 | LULUS |
| Konkurensi nyata | banyak request overlap | max_in_flight 100 | LULUS |
| Maksimal berhasil | 5 | 5 | LULUS |
| Ditolak kuota | 95 | 95 | LULUS |
| Error tak terduga | 0 | 0 | LULUS |
| Sesi valid sebelum fase klaim | 100/100 | 100/100 | LULUS |
| Tiket ganda per Mahasiswa | 0 grup duplikat | 0 grup | LULUS |
| Keunikan kode tiket | semua unik | 5/5 unik | LULUS |
| Overselling (jumlah tiket) | tiket ≤ kuota | 5 ≤ 5 | LULUS |
| Overselling (counter) | tickets_issued ≤ kuota | 5 ≤ 5 | LULUS |
| Konsistensi data | tickets_issued == COUNT(tickets) | 5 == 5 | LULUS |
| Klaim ulang pemenang | ditolak duplikat | 5/5 ditolak | LULUS |
| Klaim ulang peserta kalah | ditolak kuota | 409 QUOTA_EXHAUSTED | LULUS |
| Database uji terisolasi | bukan database utama | `campus_event_system_test` | LULUS |
| Database utama aman | snapshot identik | identik (6 tabel) | LULUS |
| Log error aplikasi uji | bersih | tidak ada log | LULUS |

## Metodologi

1. **Database terpisah**: `campus_event_system_test` dibuat dari migrasi resmi
   proyek (000–006) dengan nama database diganti; bukan database utama.
2. **Aplikasi terpisah**: salinan aplikasi di `campus-event-system-test` dengan
   konfigurasi database, `base_url`, session, dan `RewriteBase` khusus uji.
3. **Isolasi dibuktikan** sebelum uji: endpoint uji merespons 200, event uji
   terlihat lewat aplikasi uji, dan nama event uji tidak ada di database utama.
4. **Seed uji**: 100 Mahasiswa berbeda + 1 Panitia + 1 event kuota 5, tiket 0.
   Seluruh identitas uji dummy (`T26xxxxx`, `mhsNNN@example.test`).
5. **Sesi login** untuk 100 Mahasiswa disiapkan lebih dulu (tidak diukur), lalu
   setiap sesi diverifikasi lewat `GET /api/auth/me` sebelum fase klaim.
6. **Fase terukur**: 100 `POST /api/mahasiswa/tickets/claim` ditembak serentak
   memakai Node `http.Agent({ maxSockets: 100, keepAlive: true })` dan
   `Promise.all`, masing-masing dengan cookie dan CSRF token milik user-nya.
7. **Uji duplikasi**: 5 pemenang mengklaim ulang event yang sama.
8. **Uji kuota**: 1 peserta yang kalah mencoba klaim lagi setelah kuota penuh.
9. **Verifikasi DB uji**: jumlah tiket, user unik, duplikasi, keunikan kode,
   overselling, dan konsistensi counter.
10. **Snapshot DB utama** diambil sebelum dan sesudah; harus identik.
11. **Pembersihan**: database uji di-drop dan salinan aplikasi uji dihapus.

Semua operasi hanya menyentuh database dan salinan aplikasi uji. Database
utama `campus_event_system` tidak diubah (snapshot sebelum == sesudah).

### Catatan percobaan pertama

Percobaan pertama sempat menghasilkan 6 respons `401 UNAUTHENTICATED`.
Penyebabnya bukan kode aplikasi: direktori sesi pada salinan aplikasi uji masih
berisi ratusan file sesi lama yang ikut tersalin dari aplikasi utama, sehingga
sebagian sesi uji terhapus oleh mekanisme pembersihan sesi PHP. Setelah
direktori sesi salinan uji dibersihkan dan pengujian diulang dari database uji
baru, seluruh 100 sesi valid dan hasilnya lulus. Tidak ada perubahan kode
aplikasi yang dilakukan.

## Environment

| Komponen | Nilai |
|---|---|
| PHP | 8.2.12 (Apache mod_php, XAMPP) |
| Database | MariaDB 10.4.32 |
| Web server | Apache XAMPP, `mpm_winnt` `ThreadsPerChild=150` |
| `max_connections` MySQL | 151 |
| HTTP client | Node.js 24, `http.Agent` `maxSockets=100`, `keepAlive` |
| URL aplikasi uji | `http://localhost:8080/campus-event-system-test/Public` |
| Database uji | `campus_event_system_test` |
| Database utama | `campus_event_system` |

## Isi Folder

| File | Keterangan |
|---|---|
| `README.md` | Dokumen ringkasan ini. |
| `result.json` | Hasil lengkap: ringkasan HTTP, assertion DB, daftar kriteria, dan verdict. |
| `requests.csv` | Data per-request (`index,status,code,elapsed_ms`) untuk 100 permintaan. |
| `main-db-snapshot.json` | Snapshot database utama sebelum/sesudah uji + status `unchanged`. |
| `archive/2026-12-11/` | Backup bukti pengujian sebelumnya (4 file, tidak diubah). |

## Keamanan Data

Bukti ini **tidak memuat data sensitif**: tidak ada email/nama asli, password,
cookie sesi, maupun CSRF token. Yang tersimpan hanya NIM dummy, kode status
HTTP, kode error, durasi, jumlah agregat, ID event, dan angka kuota.

## Cara Mengulang (opsional)

Pengujian memerlukan database dan salinan aplikasi uji sementara. Langkah
umum: siapkan `campus_event_system_test` + seed, salin aplikasi & sesuaikan
konfigurasi (termasuk mengosongkan direktori sesi salinan), jalankan 100 request
paralel, verifikasi DB, lalu bersihkan. Rinciannya mengikuti bagian Metodologi
di atas. Lingkungan uji sementara tersebut sudah dibersihkan setelah bukti ini
disimpan.

## Kesimpulan

Sistem menangani 100 permintaan klaim bersamaan dengan benar: hanya 5 tiket
terbit sesuai kuota, 95 ditolak karena kuota, tidak ada tiket ganda, tidak ada
overselling, counter konsisten, klaim ulang ditolak dengan tepat, dan database
utama tidak tersentuh.
