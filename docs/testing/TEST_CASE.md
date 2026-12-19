# Skenario Black Box

37 skenario dijalankan pada 17 Desember 2026 dan semuanya lulus.

| Kelompok | Jumlah | Lulus | Gagal | Belum diuji |
|---|---|---|---|---|
| Autentikasi dan RBAC | 8 | 8 | 0 | 0 |
| Pengajuan dan Monitoring CR | 7 | 7 | 0 | 0 |
| Verifikasi dan Status PM | 6 | 6 | 0 | 0 |
| Validasi dan Penagihan PM Head | 5 | 5 | 0 | 0 |
| Quotation dan Invoice Presales | 6 | 6 | 0 | 0 |
| Akun dan Proyek Admin | 5 | 5 | 0 | 0 |
| **Total** | **37** | **37** | **0** | **0** |

## Cara hasil diperoleh

- Setiap skenario punya satu test di `tests/Feature/BlackBoxScenarioTest.php` dengan ID yang sama, misalnya `test_cr_03_...`. Test mengirim permintaan HTTP seperti browser, lalu memeriksa pesan dan isi database PostgreSQL.
- Skenario bertanda **(B)** juga dijalankan dengan klik di Google Chrome, karena form-nya memakai JavaScript.
- Pengujian oleh manusia belum dilakukan. Gunakan [UAT.md](UAT.md).

Menjalankan ulang:

```powershell
php artisan test --filter BlackBoxScenarioTest
```

Prasyarat umum: ada PT Alfa dengan satu akun PIC, satu proyek, satu PM penanggung jawab, satu PM Head, satu Presales, dan satu Admin. Setiap skenario dimulai dari data baru.

## 1. Autentikasi dan RBAC

| ID | Modul | Peran | Prasyarat | Langkah | Data uji | Hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|---|---|---|---|---|
| AUTH-01 (B) | Login | Semua | Akun lima peran aktif | Login, lalu buka `/dashboard` | Email dan password benar | Masuk ke dashboard sesuai peran | Kelima peran masuk ke dashboard masing-masing | Lulus |
| AUTH-02 | Login | PM | Akun aktif | Login | Password salah | Ditolak dengan pesan umum | "Email atau password yang Anda masukkan salah.", tetap belum login | Lulus |
| AUTH-03 | Login | PM | Akun aktif | Gagal login 5 kali, lalu login ke-6 | Percobaan ke-6 memakai password benar | Percobaan ke-6 ditahan | "Terlalu banyak percobaan login...", tetap belum login | Lulus |
| AUTH-04 | Login | PM | Pegawai dinonaktifkan | Login | Password benar | Ditolak | "Akun pegawai Anda sedang dinonaktifkan." | Lulus |
| AUTH-05 | Akses halaman | Tamu | Belum login | Buka 10 halaman dalam aplikasi lewat URL | Dashboard, daftar CR, admin, outstanding payment | Diarahkan ke login | Semua diarahkan ke `/login` | Lulus |
| AUTH-06 | RBAC | Semua | Sudah login | Setiap peran membuka dashboard lima peran | 25 kombinasi, `/admin/pegawai`, `/pmh/outstanding-payment` | Hanya dashboard sendiri yang terbuka | Dashboard sendiri 200, lainnya 403 | Lulus |
| AUTH-07 | Reset password | Klien | Email terdaftar | Minta tautan, atur password, pakai tautan yang sama lagi | Password `PasswordBaru1` | Tautan berlaku satu kali | Pertama berhasil, kedua ditolak, login dengan password baru berhasil | Lulus |
| AUTH-08 | Logout | Klien | Sudah login | Logout, lalu buka dashboard | - | Sesi berakhir | Diarahkan ke `/login` | Lulus |

## 2. Pengajuan dan Monitoring CR

| ID | Modul | Peran | Prasyarat | Langkah | Data uji | Hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|---|---|---|---|---|
| CR-01 (B) | Pengajuan | Klien | Punya proyek | Isi lengkap, lampirkan PDF, Submit | PDF 200 KB | Status Diajukan, kode dibuat, PM diberi tahu | Status `diajukan`, kode `CR-2026-xxxx`, notifikasi PM ada, CR tampil di daftar | Lulus |
| CR-02 | Draft | Klien | Punya proyek | Isi proyek dan judul, Simpan Draft | Isian lain kosong | Tersimpan sebagai draft | Hanya tampil di Draft CR, tidak ada notifikasi | Lulus |
| CR-03 | Batas teks | Klien | Punya proyek | Submit dengan panjang berbeda | Judul 155 dan 156, CR Owner 50 dan 51 karakter | 155 dan 50 diterima, 156 dan 51 ditolak | Sesuai, dengan pesan batas maksimal | Lulus |
| CR-04 | Batas teks | Klien | Punya proyek | Submit dengan panjang berbeda | Detail CR dan catatan 25.000 dan 25.001 karakter | 25.000 diterima, 25.001 ditolak | Sesuai | Lulus |
| CR-05 | Tanggal | Klien | Punya proyek | Submit dengan target berbeda | Pengajuan 16 Des 2026, target 15 dan 16 Des 2026 | Target sebelum pengajuan ditolak | 15 Des ditolak, 16 Des diterima | Lulus |
| CR-06 | Lampiran | Klien | Punya proyek | Unggah dokumen CR | DOCX, PDF 5.121 KB, PDF 5.120 KB | Hanya PDF sampai 5 MB | Dua yang pertama ditolak, yang ketiga diterima | Lulus |
| CR-07 | Akses lintas klien | Klien | Ada CR dan invoice milik PT Beta | Buka detail, edit, PDF, invoice, dan hapus lewat URL. Cari dan ekspor. Ajukan ke proyek PT Beta | ID milik PT Beta | Semua ditolak, data tidak terlihat | 403 pada kelima akses, tidak muncul di pencarian dan CSV, proyek ditolak | Lulus |

## 3. Verifikasi dan Status PM

| ID | Modul | Peran | Prasyarat | Langkah | Data uji | Hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|---|---|---|---|---|
| PM-01 (B) | Verifikasi | PM | CR Diajukan | Isi mandays, simpan | 2, 5, dan 1 hari | CR diteruskan ke PM Head | Status `awaiting_pmh`, total 8 mandays, PM Head diberi tahu | Lulus |
| PM-02 | Angka mandays | PM | CR Diajukan | Simpan dengan nilai berbeda | -1, 100000, 1.5, abc, kosong, 0, 99999 | Hanya bilangan bulat 0 sampai 99.999 | Lima nilai pertama ditolak, 0 dan 99999 diterima | Lulus |
| PM-03 | Solution paper | PM | CR Diajukan | Pilih "Ya", simpan tanpa lalu dengan berkas | PDF 50 KB | Berkas wajib bila dipilih "Ya" | Tanpa berkas ditolak, dengan berkas tersimpan | Lulus |
| PM-04 | Penugasan | PM lain | CR milik PM berbeda | Simpan verifikasi dan ubah status | - | Ditolak | 403, status tetap `diajukan` | Lulus |
| PM-05 (B) | Status | PM | CR Development | Ubah status bertahap dengan catatan | SIT, UAT, Training, Go-Live | Maju satu per satu | Semua berhasil, tanggal go-live terisi hari ini, empat catatan masuk riwayat | Lulus |
| PM-06 | Status | PM | CR SIT dan CR Analisa | Loncat ke Go-Live, mundur ke Development, tolak tanpa alasan | Alasan kosong | Semua ditolak | Ditolak dengan pesan, status tidak berubah | Lulus |

## 4. Validasi dan Penagihan PM Head

| ID | Modul | Peran | Prasyarat | Langkah | Data uji | Hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|---|---|---|---|---|
| PMH-01 (B) | Validasi | PM Head | CR menunggu keputusan | Setujui | Catatan "Lanjutkan" | CR diteruskan ke Presales | Status `validated`, nama penyetuju tercatat, Presales diberi tahu | Lulus |
| PMH-02 (B) | Reject tanpa catatan | PM Head | CR menunggu keputusan | Tolak | Catatan kosong dan hanya spasi | Ditolak sistem | "Alasan penolakan / pembatalan wajib diisi...", status tidak berubah | Lulus |
| PMH-03 | Reject dengan catatan | PM Head, PM | CR menunggu keputusan | Tolak, lalu PM mengajukan ulang | Catatan 2.001 dan 2.000 karakter | 2.001 ditolak, 2.000 diterima, PM bisa merevisi | Sesuai, setelah revisi status kembali `awaiting_pmh` | Lulus |
| PMH-04 | Keputusan ganda | PM Head | CR baru saja disetujui | Setujui lagi, lalu tolak | - | Ditolak | "...tidak sedang menunggu keputusan PM Head.", tetap `validated` | Lulus |
| PMH-05 | Outstanding payment | PM Head | Tiga invoice | Buka halaman, filter Lunas, ekspor CSV | Rp 4 juta belum bayar dan lewat tempo, Rp 6 juta lunas, Rp 9 juta batal | Yang batal tidak dihitung | Total Rp 4.000.000, 2 baris, 1 lewat tempo, filter 1 baris, CSV berisi data | Lulus |

## 5. Quotation dan Invoice Presales

| ID | Modul | Peran | Prasyarat | Langkah | Data uji | Hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|---|---|---|---|---|
| PRE-01 | Quotation | Presales | CR belum disetujui PM Head | Simpan quotation | Rp 1.000.000 | Ditolak | Ditolak, tidak ada invoice | Lulus |
| PRE-02 (B) | Quotation | Presales | CR disetujui | Simpan harga dan dua termin | Rp 25.500.000 = 10.200.000 + 15.300.000 | CR masuk Development | Status `development`, termin 40% dan 60%, dua nomor invoice berbeda | Lulus |
| PRE-03 | Angka negatif | Presales | CR disetujui | Simpan dengan nilai berbeda | Harga -1, 0, dan 14 digit, termin -500 | Ditolak | Semua ditolak, tidak ada invoice | Lulus |
| PRE-04 | Jumlah termin | Presales | CR disetujui | Simpan termin yang tidak pas | Harga Rp 1 juta, termin Rp 900 ribu dan Rp 1,1 juta | Ditolak dengan selisihnya | "Kurang Rp 100.000" dan "Kelebihan Rp 100.000" | Lulus |
| PRE-05 (B) | Penerbitan invoice | Presales, Klien | CR UAT lalu Go-Live | Terbitkan sebelum dan sesudah go-live | Jatuh tempo sebelum dan sesudah tanggal invoice | Hanya bisa setelah go-live dengan jatuh tempo wajar | Dua percobaan pertama ditolak, ketiga berhasil, klien mengunduh PDF | Lulus |
| PRE-06 | Duplikasi invoice | Presales | Invoice sudah terbit | Terbitkan lagi, lalu simpan ulang quotation sebagai termin baru | Termin yang sama | Tidak ada invoice ganda | "...sudah pernah diterbitkan.", tetap satu invoice | Lulus |

## 6. Akun dan Proyek Admin

| ID | Modul | Peran | Prasyarat | Langkah | Data uji | Hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|---|---|---|---|---|
| ADM-01 | Pegawai | Admin | - | Tambah pegawai, lalu login sebagai pegawai itu | Email `Budi@ITPI.test`, peran Presales | Akun langsung bisa dipakai | Login berhasil dan masuk dashboard Presales | Lulus |
| ADM-02 | Duplikasi akun | Admin | Pegawai ITPI-1 ada | Tambah pegawai kembar | NIP `itpi-1`, email `BUDI@itpi.test` | Ditolak walau beda huruf besar | Keduanya ditolak | Lulus |
| ADM-03 | Klien | Admin | - | Daftarkan klien, PIC, dan proyek | Nama 50/51, singkatan 10/11, alamat 255/256, proyek 150/151 karakter | Nilai batas diterima, di atasnya ditolak | Sesuai, PIC bisa login dan melihat proyeknya | Lulus |
| ADM-04 | Proyek | Admin | Dua PM | Tambah proyek | PM kembar, dua PM berbeda, kode `PRJ-X` dan `prj-x` | PM kembar dan kode kembar ditolak | Sesuai | Lulus |
| ADM-05 | Perlindungan data | Admin | Proyek punya CR | Hapus proyek, hapus PM-nya, hapus dan nonaktifkan akun sendiri | - | Semua ditolak | Semua ditolak, data tetap ada | Lulus |
