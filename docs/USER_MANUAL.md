# Manual Pengguna Monitoring Change Request

Aplikasi ini mencatat permintaan perubahan sistem (Change Request, disingkat CR) dari pengajuan sampai pembayaran. Semua gambar memakai data contoh.

Buka bagian sesuai peran Anda: [Klien](#klien), [Project Manager](#project-manager-pm), [PM Head](#pm-head), [Presales](#presales), atau [Admin](#admin).

## Alur CR

| Tahap | Dikerjakan oleh | Hasil |
|---|---|---|
| 1. Diajukan | Klien | CR masuk ke PM |
| 2. Review PM | PM | Estimasi hari kerja dan solution paper |
| 3. Approval PM Head | PM Head | Disetujui, atau dikembalikan ke PM |
| 4. Quotation | Presales | Harga dan termin pembayaran |
| 5. Development | PM | Development, SIT, UAT, Training (opsional), Go-Live |
| 6. Invoice | Presales | Invoice terbit dan pembayaran dicatat |

## Untuk semua pengguna

### Login

![Halaman login](images/login.png)

1. Masukkan email dan password dari Admin, lalu klik **LOGIN**.
2. Bila lupa password, klik **Forgot Username or Password?** dan ikuti tautan yang dikirim ke email. Tautan hanya bisa dipakai sekali.

Setelah lima kali salah, login ditahan selama satu menit.

### Mengganti password

![Halaman profil](images/client-profil.png)

Buka **Pengaturan** (pada Admin: **Profil & Akun**), isi password lama dan password baru minimal 8 karakter, lalu klik **Simpan password**. Perangkat lain yang memakai akun Anda akan keluar otomatis.

### Notifikasi

![Halaman notifikasi](images/client-notifikasi.png)

Angka merah di menu **Notifikasi** menunjukkan pemberitahuan yang belum dibaca. Klik satu pemberitahuan untuk membuka CR-nya.

## Klien

### Memantau CR

![Dashboard klien](images/client-dashboard.png)

Dashboard menampilkan jumlah CR perusahaan Anda pada setiap tahap. Daftar lengkapnya ada di **Semua CR**.

![Daftar CR klien](images/client-daftar-cr.png)

Gunakan kotak pencarian untuk mencari judul atau nomor CR, dan pilihan **Semua Status** untuk menyaring. Pada layar kecil, geser tabel ke kanan untuk melihat tombol **Detail**.

### Mengajukan CR

![Form pengajuan CR](images/client-form-cr.png)

1. Buka **Ajukan CR**.
2. Isi semua kolom bertanda bintang merah: CR Owner, proyek, nama CR, target go-live, dan detail.
3. Bila ada, lampirkan PDF maksimal 5 MB atau tautan Google Drive.
4. Klik **Submit CR**. CR berstatus **Diajukan** dan PM langsung diberi tahu.

Bila belum lengkap, klik **Simpan Draft**. Draft cukup berisi proyek dan nama CR, dan bisa dilanjutkan dari **Draft CR**.

![Daftar draft](images/client-draft.png)

CR yang sudah diajukan tidak bisa Anda ubah lagi. Hubungi PM bila ada perbaikan. Bila proyek Anda tidak ada dalam pilihan, minta Admin menambahkannya.

| Isian | Batas |
|---|---|
| Nama CR | 155 karakter |
| CR Owner | 50 karakter |
| Detail CR dan catatan | Masing-masing 25.000 karakter |
| Target go-live | Tidak boleh sebelum tanggal pengajuan |

### Melihat hasil dan mengunduh dokumen

![Detail CR klien](images/client-detail-cr.png)

Detail CR menampilkan posisi CR, informasi pengajuan, dan dokumennya. Klik **Ekspor PDF** untuk mengunduh ringkasannya. Invoice bisa diunduh dari halaman yang sama setelah diterbitkan Presales.

## Project Manager (PM)

![Dashboard PM](images/pm-dashboard.png)

Dashboard menunjukkan CR yang butuh persetujuan dan tren CR enam bulan terakhir. Anda hanya bisa memproses CR dari proyek yang ditugaskan kepada Anda.

### Memverifikasi CR

![Form verifikasi PM](images/pm-verifikasi.png)

1. Buka CR berstatus **Diajukan**, lalu pilih tab **Verifikasi CR**.
2. Isi estimasi hari kerja untuk analisis, development, dan testing.
3. Tentukan apakah perlu solution paper. Bila **Ya**, unggah PDF-nya.
4. Klik **Verifikasi CR**. CR diteruskan ke PM Head.

Bila PM Head mengembalikan CR, alasannya terlihat di detail CR. Perbaiki isian di tab yang sama, lalu kirim ulang.

### Memperbarui status pengerjaan

![Form status CR](images/pm-status.png)

1. Buka tab **Status CR**.
2. Pilih tahap berikutnya dan tulis catatan bila perlu.
3. Untuk Go-Live, isi nomor, tanggal, dan berkas berita acara.
4. Klik **Update Status CR**.

Status hanya bisa maju satu tahap dan tidak bisa mundur. Training boleh dilewati. Bila tanggal berita acara kosong saat Go-Live, aplikasi memakai tanggal hari itu.

Untuk melihat semua CR yang sedang dikerjakan, buka Dev Board melalui alamat `/dev-board`.

![Dev Board](images/pm-devboard.png)

## PM Head

![Dashboard PM Head](images/pmh-dashboard.png)

### Menyetujui atau menolak CR

![Halaman review PM Head](images/pmh-review.png)

1. Buka CR berstatus **Approval PM Head** dari dashboard, notifikasi, atau menu **Change Request**.
2. Periksa estimasi, catatan PM, dan dokumen.
3. Di bagian bawah, tulis catatan lalu pilih setujui atau tolak.

Alasan wajib diisi saat menolak, maksimal 2.000 karakter. CR yang ditolak kembali ke PM. CR yang disetujui diteruskan ke Presales dan keputusannya tidak bisa diulang.

### Memantau pembayaran

![Outstanding payment](images/pmh-outstanding.png)

Menu **Outstanding Payment** menampilkan termin yang belum dan sudah dibayar. Invoice yang dibatalkan tidak dihitung. Klik **Ekspor Rekap (CSV)** untuk membukanya di Excel. Isi ekspor mengikuti pencarian dan filter yang sedang dipakai.

### Merangkap sebagai PM

Bila Admin mengizinkan, Anda bisa beralih ke mode PM lewat **Ganti Role** di menu akun kanan atas. Dalam mode PM, Anda tidak bisa menyetujui CR. Mode kembali ke PM Head setiap kali login.

## Presales

![Dashboard Presales](images/presales-dashboard.png)

Menu **Butuh Persetujuan** berisi CR yang sudah disetujui PM Head dan menunggu quotation.

### Membuat quotation

![Form quotation](images/presales-quotation.png)

1. Buka CR, lalu pilih tab **Quotation**.
2. Isi tanggal, masa berlaku, dan tujuan pengiriman.
3. Isi **Total Harga Penawaran**. Angka ini sudah termasuk PPN, dan aplikasi menampilkan rinciannya.
4. Tambahkan termin. Pilih persentase, atau **Sisa** untuk termin terakhir.
5. Simpan setelah alokasi termin menunjukkan 100%. CR masuk tahap Development.

Jumlah semua termin harus sama dengan harga penawaran. Nomor invoice dibuat otomatis.

### Menerbitkan invoice dan mencatat pembayaran

![Data pembayaran dan GR](images/presales-pembayaran.png)

Tab **Data Pembayaran & GR** terbuka setelah CR Go-Live.

1. Isi tanggal invoice dan jatuh tempo, lalu klik **Terbitkan Invoice**. Klien langsung diberi tahu.
2. Setelah dibayar, unggah bukti pembayaran dan isi nomor GR.
3. Ubah **Status Pembayaran** menjadi **Lunas**, lalu simpan. Mengunggah bukti saja tidak mengubah status.

Terbitkan invoice sebelum menandainya Lunas, karena invoice yang sudah lunas tidak bisa diterbitkan. Koreksi invoice lunas hanya bisa dilakukan Admin.

## Admin

![Dashboard Admin](images/admin-dashboard.png)

Urutan untuk klien baru: tambahkan PM di **Kelola Pegawai**, daftarkan perusahaan di **Kelola Klien**, lalu buat proyek di **Kelola Proyek**.

### Mengelola pegawai

![Daftar pegawai](images/admin-pegawai.png)

1. Klik **Tambah Pegawai & Akun**.
2. Isi NIP, nama, email, nomor HP, dan minimal salah satu dari divisi, departemen, atau jabatan.
3. Pilih peran bila pegawai perlu login. Tanpa peran, pegawai hanya tercatat sebagai data.
4. Bila password dikosongkan, aplikasi membuat password acak yang **hanya ditampilkan sekali**. Catat sebelum berpindah halaman.

![Form pegawai](images/admin-form-pegawai.png)

Klik label status untuk mengaktifkan atau menonaktifkan akun. Gunakan nonaktif untuk pegawai yang keluar, agar riwayatnya tetap ada.

Aplikasi menolak penghapusan pegawai yang masih menjadi PM proyek atau pernah membuat CR. Anda juga tidak bisa menghapus, menonaktifkan, atau mengganti peran akun sendiri.

### Mendaftarkan klien

![Daftar klien](images/admin-klien.png)

![Form klien](images/admin-form-klien.png)

Isi nama perusahaan dan data PIC Marketing, Procurement, dan IT. Setiap PIC mendapat akun login sendiri, jadi emailnya harus berbeda.

### Mengelola proyek

![Daftar proyek](images/admin-proyek.png)

![Form proyek](images/admin-form-proyek.png)

Pilih klien, nama proyek, dan PM utama. Satu proyek bisa memiliki dua PM. Kode proyek dibuat otomatis. Proyek yang sudah memiliki CR tidak bisa dihapus atau dipindahkan ke klien lain.

## Bila ada kendala

| Yang terlihat | Penyebab dan solusi |
|---|---|
| "Terlalu banyak percobaan login" | Tunggu satu menit, lalu coba lagi |
| "Akun pegawai Anda sedang dinonaktifkan" | Hubungi Admin |
| Halaman 403 | Peran Anda tidak memiliki akses, atau CR ditugaskan ke PM lain |
| Halaman 419 | Halaman terlalu lama terbuka. Muat ulang, lalu isi lagi |
| Tab bertanda gembok | CR belum sampai pada tahap itu |
| Berkas ditolak | Gunakan PDF maksimal 5 MB. Bukti bayar, invoice, dan GR juga boleh JPG atau PNG |
| Laporan PDF berisi 250 CR | PDF hanya memuat yang terbaru. Gunakan ekspor Excel untuk data lengkap |
