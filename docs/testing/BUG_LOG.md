# Bug Log

Pengujian 16 dan 17 Desember 2026 menemukan 12 bug. Semuanya sudah diperbaiki. Ada 9 temuan lain yang masih terbuka, 3 di antaranya menunggu keputusan aturan bisnis.

| Keparahan | Diperbaiki | Terbuka |
|---|---|---|
| Tinggi | 3 | 0 |
| Sedang | 5 | 2 |
| Rendah | 4 | 7 |
| **Total** | **12** | **9** |

Arti keparahan: **Tinggi** membuat fitur utama mati atau data salah. **Sedang** mengganggu pekerjaan tetapi ada jalan lain. **Rendah** hanya muncul pada masukan tidak wajar atau soal kerapian.

Setiap perbaikan didahului test yang gagal di `tests/Feature/BugRegressionTest.php`. Nama test memuat nomor bug-nya, misalnya `test_bug_t03_...`.

## Bug yang sudah diperbaiki

| ID | Deskripsi | Langkah reproduksi | Keparahan | Penyebab | Perbaikan | Status |
|---|---|---|---|---|---|---|
| T01 | Daftar CR, dev board, outstanding payment, notifikasi, dan master data error 500 bila filter berbentuk array | Buka `/change-requests?status[]=uat` | Sedang | Blade dan controller menganggap semua filter berupa teks | Middleware `RejectMalformedInput` mengabaikan filter berbentuk array | Selesai |
| T02 | Teks yang bukan UTF-8 menjadi error 500 | Buka `/change-requests?search=%FF%FE` | Rendah | PostgreSQL menolak byte yang tidak valid | Middleware yang sama menjawab 400 | Selesai |
| T03 | Mengubah kode proyek menjadi kode yang sudah ada dengan huruf kecil menjadi error 500 | Proyek `PRJ-AAA` ada, ubah proyek lain menjadi `prj-aaa` | Sedang | Keunikan diperiksa sebelum kode diubah ke huruf besar | Kode diubah ke huruf besar sebelum validasi | Selesai |
| T04 | NIP kembar dengan huruf berbeda hanya menampilkan "Gagal menambahkan pegawai" | NIP `ITPI-01` ada, tambah `itpi-01` | Rendah | Sama dengan T03 | NIP diubah ke huruf besar sebelum validasi, pesannya kini "sudah digunakan" | Selesai |
| T05 | Admin bisa menonaktifkan atau menurunkan peran akunnya sendiri, sehingga aplikasi bisa kehilangan semua admin | Login sebagai admin, buka Kelola Pegawai, nonaktifkan diri sendiri | Tinggi | Tidak ada pemeriksaan akun sendiri | Nonaktif, hapus, dan ganti peran akun sendiri ditolak | Selesai |
| T06 | Menghapus pegawai yang menjadi PM mengosongkan PM di proyek dan CR tanpa peringatan | Hapus pegawai PM yang punya proyek | Tinggi | Hanya pembuat CR yang diperiksa | Ditolak sampai PM proyeknya diganti | Selesai |
| T07 | Termin Rp 0 bisa tersimpan | Harga Rp 1.000, termin 0,001 dan 999,999 | Rendah | Nominal diperiksa sebelum dibulatkan ke dua desimal | Dibulatkan dulu, harga maksimal dua desimal | Selesai |
| T08 | Tanggal, email, termin, atau klien dengan tipe data salah menjadi error 500 | Kirim `client_id=abc` ke form proyek | Rendah | Aturan validasi berikutnya tetap berjalan walau tipenya salah | Tipe data diperiksa lebih dulu | Selesai |
| T09 | Ekspor PDF laporan CR mati karena kehabisan memori | Ekspor sekitar 1.200 CR dengan `memory_limit` 512 MB | Tinggi | Semua baris dimuat ke DomPDF | PDF memuat 250 CR terbaru dan menyebut jumlah totalnya. Data lengkap lewat Excel | Selesai |
| T10 | Antara pukul 00.00 dan 07.00 WIB, tanggal pengajuan dan go-live otomatis tercatat sehari sebelumnya. Jam cetak PDF meleset 7 jam | Ajukan CR pukul 00.30 WIB tanpa mengisi tanggal | Sedang | Aplikasi memakai zona waktu UTC | `APP_TIMEZONE`, bawaannya `Asia/Jakarta` | Selesai |
| T11 | Di daftar CR, menu yang menyala adalah Dashboard | Ajukan CR, lalu lihat menu kiri | Sedang | Daftar CR tanpa parameter `view` dianggap dashboard | Dashboard menyala hanya pada halaman dashboard | Selesai |
| T12 | Mengganti peran PM yang masih memegang proyek membuat CR-nya macet, karena PM lain mendapat 403 | Ubah peran PM proyek menjadi Presales | Sedang | Penugasan tidak diperiksa saat peran diganti | Ditolak sampai PM proyeknya diganti | Selesai |

**Dampak T10 pada data lama:** waktu yang tersimpan sebelum perbaikan memakai UTC dan kini tampil 7 jam lebih awal. Ini hanya mengenai data di komputer pengembang, karena staging belum ada.

## Temuan yang masih terbuka

| ID | Temuan | Langkah reproduksi | Keparahan | Penyebab | Saran | Status |
|---|---|---|---|---|---|---|
| T13 | Invoice bisa ditandai Lunas tanpa bukti bayar dan sebelum diterbitkan. Setelah itu invoice tidak bisa diterbitkan dan klien tidak bisa membukanya | CR go-live, pilih Lunas pada termin yang belum terbit | Sedang | Belum ada aturan yang melarang | Wajibkan invoice terbit, dan bukti bayar bila status Lunas | **Perlu keputusan** |
| T14 | Total Outstanding Payment ikut menghitung termin CR yang belum go-live | Buat quotation, lalu buka Outstanding Payment | Sedang | Semua termin berstatus menunggu dihitung | Pastikan apakah yang dimaksud hanya invoice terbit | **Perlu keputusan** |
| T15 | Mandays 0, 0, 0 diterima | PM menyimpan verifikasi dengan semua nilai 0 | Rendah | Batas bawah tiap isian adalah 0 | Wajibkan total minimal 1 | **Perlu keputusan** |
| T16 | Notifikasi PM Head, Presales, dan Admin dipakai bersama. Bila satu orang membaca atau menghapusnya, notifikasi hilang untuk rekan seperannya | Dua PM Head, salah satu menghapus notifikasi | Rendah | Satu baris notifikasi untuk satu peran | Buat satu baris per akun bila ada lebih dari satu orang per peran | Terbuka |
| T17 | Pada layar 1366 px, kolom Aksi di daftar CR, proyek, dan outstanding payment harus digeser dulu | Buka daftar CR di laptop 1366 x 768 | Rendah | Tabel lebih lebar dari area isi | Perkecil jarak kolom atau kunci kolom Aksi | Terbuka |
| T18 | Halaman login memuat Tailwind dari `cdn.tailwindcss.com`, yang tidak ditujukan untuk production. Ikon dan font lain juga dari CDN | Buka login tanpa internet | Rendah | Aset belum disimpan di server | Simpan CSS dan font di `public/` | Terbuka |
| T19 | Ekspor CSV memuat semua data ke memori: 153 MB untuk 18.745 CR dan 208 MB untuk 22.246 invoice | Ekspor pada data uji performa | Rendah | Memakai `get()`, bukan pembacaan bertahap | Pakai `lazyById()`. Sementara ini `memory_limit` 256 MB | Terbuka |
| T20 | Kode yang tidak dipakai: `MasterClientController`, `MasterPegawaiController`, `MasterStatusController`, `PasswordController`, `VerificationCodeMail`, dan view register, verify-otp, check-email, master/status | Tidak ada route yang mengarah ke sana | Rendah | Sisa versi lama | Hapus setelah disetujui | Terbuka |
| T21 | `cr_monitoring_complete.sql` tertinggal dari migrasi: tidak punya riwayat status, PM, CR Owner, dan tautan dokumen | Bandingkan dengan `database/migrations` | Rendah | Dibuat September 2026 | Jangan dipakai. Buat ulang dengan `pg_dump` saat serah terima | Terbuka |

## Hasil tinjauan kode

**Arsitektur Laravel.** Alur CR sudah rapi: aturan status ada di `ChangeRequest`, langkah kerja di `app/Services`, validasi di `app/Http/Requests`, dan hak akses di policy. Perubahan status, invoice, dan notifikasi berada dalam satu transaksi dengan baris CR terkunci. Dua hal belum seragam:

- Controller admin (klien, pegawai, proyek) masih memuat validasi dan transaksi sendiri, tidak lewat Form Request dan Service.
- Dashboard PM Head dan halaman review Presales masih berisi kueri di `routes/web.php`.

**Efisiensi kueri.** Tidak ditemukan N+1 pada halaman yang diuji, dan `preventLazyLoading` menjaganya saat test. Halaman memakai 3 sampai 14 kueri, kecuali dashboard admin 25 kueri. Detail klien di admin memuat semua CR klien tanpa halaman. Angkanya ada di [PERFORMA.md](PERFORMA.md).

**Struktur Blade.** Empat file terlalu besar karena CSS dan JavaScript ditulis di dalamnya: `layouts/app` (2.434 baris), `cr/create` (2.399), `presales/review` (1.760), dan `cr/show` (778). Form klien dan form PM di `cr/create` juga menduplikasi banyak isian. Pemecahan sebaiknya dilakukan setelah UAT agar tampilan tidak berubah di tengah pengujian.

## Status bug laporan sebelumnya

[LAPORAN_BUG.md](../LAPORAN_BUG.md) masih menulis BUG-002 sampai BUG-009 sebagai Open. Kedelapannya kini dijaga test yang lulus.

| ID lama | Dijaga oleh |
|---|---|
| BUG-002 hak akses dan IDOR | `AuthorizationTest`, `SecurityAccessControlTest`, CR-07 |
| BUG-003 ubah password | `ClientRoleFullTest` |
| BUG-004 nama proyek dan dokumen tidak tampil | `ChangeRequestFeatureTest` |
| BUG-005 CR Owner tidak tersimpan | `ChangeRequestFeatureTest`, CR-03 |
| BUG-006 outstanding payment memakai data palsu | `PMHeadFeatureTest`, PMH-05 |
| BUG-007 quotation tanpa persetujuan | `PresalesFeatureTest`, PRE-01 |
| BUG-008 ekspor PDF | `ChangeRequestFeatureTest`, `EndToEndWorkflowTest` |
| BUG-009 test tidak sesuai skema | Seluruh test berjalan pada PostgreSQL |
