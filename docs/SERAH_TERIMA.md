# Pelatihan dan Serah Terima

Bagian 1 diisi setelah pelatihan. Bagian 2 diisi saat serah terima.

## 1. Template Berita Acara Pelatihan

**BERITA ACARA PELATIHAN PENGGUNA**
**Aplikasi Monitoring Change Request**

Nomor: ______________________

Pada hari ______________, tanggal ______________, pukul ________ sampai ________, bertempat di ______________________, telah dilaksanakan pelatihan penggunaan aplikasi Monitoring Change Request.

**Materi**

| No | Materi | Peserta | Terlaksana |
|---|---|---|---|
| 1 | Login, ganti password, dan notifikasi | Semua peran | [ ] |
| 2 | Pegawai, klien, dan proyek | Admin | [ ] |
| 3 | Pengajuan, draft, dan pemantauan CR | Klien | [ ] |
| 4 | Verifikasi, estimasi, dan status pengerjaan | PM | [ ] |
| 5 | Persetujuan dan outstanding payment | PM Head | [ ] |
| 6 | Quotation, termin, invoice, dan pembayaran | Presales | [ ] |

**Daftar hadir**

| No | Nama | Jabatan | Peran di aplikasi | Tanda tangan |
|---|---|---|---|---|
| 1 | | | | |
| 2 | | | | |
| 3 | | | | |
| 4 | | | | |
| 5 | | | | |

**Pertanyaan dan tindak lanjut**

| No | Pertanyaan atau masukan | Tindak lanjut | Penanggung jawab |
|---|---|---|---|
| | | | |
| | | | |

| Pemateri | Perwakilan peserta |
|---|---|
| Tanda tangan: | Tanda tangan: |
| &nbsp;<br>&nbsp;<br>&nbsp; | |
| Nama: | Nama: |
| Jabatan: | Jabatan: |
| Tanggal: | Tanggal: |

---

## 2. Checklist Serah Terima

Versi yang diserahkan (tag atau commit): ______________________

### Source code

- [ ] Akses repository diberikan kepada: ______________________
- [ ] Semua perubahan sudah di-commit dan diberi tag
- [ ] `.env` dan file rahasia tidak ada di repository
- [ ] `php artisan test` dijalankan pada versi ini. Lulus: ______ Gagal: ______

### Skrip database

- [ ] Migrasi di `database/migrations`, yaitu sumber utama struktur database
- [ ] Struktur database terbaru, dibuat dengan `pg_dump --schema-only --no-owner`
- [ ] Data contoh: `UserSeeder` dan `DemoDataSeeder`
- [ ] Backup terakhir beserta tanggalnya: ______________________
- [ ] Restore backup sudah diuji

Jangan menyerahkan `cr_monitoring_complete.sql`. Isinya dari September 2026 dan tertinggal dari migrasi.

### Akun server dan layanan

Dokumen ini hanya mencatat nama akun. **Jangan menulis password di sini.** Serahkan password lewat pengelola password, lalu penerima menggantinya.

| Layanan | Alamat | Nama akun | Penerima | Password sudah diganti |
|---|---|---|---|---|
| Server (SSH) | | | | [ ] |
| PostgreSQL | | | | [ ] |
| Admin aplikasi | | | | [ ] |
| SMTP | | | | [ ] |
| Domain dan DNS | | | | [ ] |
| Tempat penyimpanan backup | | | | [ ] |

- [ ] `APP_KEY` diserahkan lewat pengelola password
- [ ] Akses pengembang yang tidak diperlukan sudah dicabut
- [ ] Akun demo berakhiran `@itpi.test` sudah dihapus dari server

### Dokumentasi

- [ ] [Manual pengguna](USER_MANUAL.md)
- [ ] [Panduan staging](deployment/PANDUAN_STAGING.md)
- [ ] [Skenario pengujian](testing/TEST_CASE.md), [bug log](testing/BUG_LOG.md), dan [hasil performa](testing/PERFORMA.md)
- [ ] [UAT](testing/UAT.md) beserta berita acara yang sudah ditandatangani
- [ ] [Dokumentasi basis data](database)
- [ ] [Dokumentasi keamanan](keamanan)

### Temuan terbuka yang diketahui penerima

- [ ] Daftar temuan terbuka di [bug log](testing/BUG_LOG.md) sudah dijelaskan dan disepakati tindak lanjutnya

| Yang menyerahkan | Yang menerima |
|---|---|
| Tanda tangan: | Tanda tangan: |
| &nbsp;<br>&nbsp;<br>&nbsp; | |
| Nama: | Nama: |
| Jabatan: | Jabatan: |
| Tanggal: | Tanggal: |
