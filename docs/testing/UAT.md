# User Acceptance Testing (UAT)

Dokumen ini dipakai oleh perwakilan tiap peran untuk memastikan aplikasi sesuai dengan pekerjaan sehari-hari. Anda tidak perlu memahami hal teknis.

## Sebelum mulai

- Gunakan alamat aplikasi dan akun yang diberikan panitia.
- Siapkan satu file PDF berukuran di bawah 5 MB untuk dilampirkan.
- Jalankan skenario sesuai urutan: Admin, Klien, PM, PM Head, Presales. Satu CR yang sama dipakai sampai selesai.
- Isi kolom Hasil dengan **Sesuai** atau **Tidak sesuai**. Bila tidak sesuai, tulis yang terjadi pada kolom Catatan dan simpan tangkapan layarnya.

## Admin

| No | Yang Anda lakukan | Yang seharusnya terjadi | Hasil | Catatan |
|---|---|---|---|---|
| A1 | Tambahkan pegawai baru dengan peran PM | Pegawai muncul di daftar dan bisa login | | |
| A2 | Tambahkan pegawai lain dengan email yang sama | Aplikasi menolak dan menjelaskan sebabnya | | |
| A3 | Daftarkan perusahaan klien beserta PIC-nya | Perusahaan muncul di daftar, PIC bisa login | | |
| A4 | Tambahkan proyek untuk klien itu dan pilih PM-nya | Proyek muncul lengkap dengan nama PM | | |
| A5 | Nonaktifkan satu pegawai, lalu coba login dengan akunnya | Login ditolak dengan pesan akun nonaktif | | |

## Klien

| No | Yang Anda lakukan | Yang seharusnya terjadi | Hasil | Catatan |
|---|---|---|---|---|
| K1 | Login dan lihat dashboard | Hanya CR perusahaan Anda yang dihitung | | |
| K2 | Mulai mengisi pengajuan, lalu simpan sebagai draft | Pengajuan ada di menu Draft CR | | |
| K3 | Lanjutkan draft, lampirkan PDF, lalu ajukan | CR berpindah ke Semua CR dengan status Diajukan | | |
| K4 | Cari CR Anda dengan sebagian judulnya | CR ditemukan | | |
| K5 | Setelah CR diproses, buka menu Notifikasi | Setiap perubahan status diberitahukan | | |
| K6 | Setelah invoice terbit, unduh invoice dan detail CR | Kedua PDF terbuka dan isinya benar | | |

## Project Manager (PM)

| No | Yang Anda lakukan | Yang seharusnya terjadi | Hasil | Catatan |
|---|---|---|---|---|
| P1 | Buka Notifikasi, lalu klik pemberitahuan CR baru | Langsung masuk ke detail CR | | |
| P2 | Isi estimasi hari kerja dan unggah solution paper | CR diteruskan ke PM Head | | |
| P3 | Setelah CR dikembalikan PM Head, baca alasannya lalu perbaiki | Alasan terlihat jelas, CR bisa diajukan ulang | | |
| P4 | Ubah status dari Development sampai UAT | Status maju satu per satu dan klien diberi tahu | | |
| P5 | Coba langsung memilih Go-Live dari tahap Development | Pilihan itu tidak tersedia | | |
| P6 | Ubah status menjadi Go-Live beserta nomor berita acara | CR berstatus Go-Live dengan tanggal yang benar | | |

## PM Head

| No | Yang Anda lakukan | Yang seharusnya terjadi | Hasil | Catatan |
|---|---|---|---|---|
| H1 | Buka CR yang menunggu persetujuan | Estimasi, dokumen, dan catatan PM terlihat | | |
| H2 | Tolak CR tanpa menulis alasan | Aplikasi meminta alasan | | |
| H3 | Tolak CR dengan alasan | CR kembali ke PM | | |
| H4 | Setujui CR yang sudah direvisi | CR diteruskan ke Presales | | |
| H5 | Buka Outstanding Payment | Total tagihan sesuai dengan perhitungan Anda | | |
| H6 | Ekspor rekap dan buka di Excel | Isinya sama dengan halaman | | |

## Presales

| No | Yang Anda lakukan | Yang seharusnya terjadi | Hasil | Catatan |
|---|---|---|---|---|
| S1 | Buka CR yang sudah disetujui dan isi harga | Nilai layanan dan PPN terhitung benar | | |
| S2 | Simpan dengan jumlah termin yang tidak sama dengan harga | Aplikasi menolak dan menyebutkan selisihnya | | |
| S3 | Perbaiki termin, lalu simpan | CR masuk tahap Development | | |
| S4 | Setelah Go-Live, terbitkan invoice termin pertama | Klien diberi tahu dan bisa mengunduh invoice | | |
| S5 | Unggah bukti bayar, isi nomor GR, dan pilih Lunas | Status termin menjadi Lunas | | |

## Pertanyaan untuk diputuskan saat UAT

| No | Pertanyaan | Keputusan |
|---|---|---|
| 1 | Bolehkah invoice ditandai Lunas tanpa bukti bayar, atau sebelum diterbitkan? | |
| 2 | Apakah Total Outstanding hanya menghitung invoice yang sudah terbit? Saat ini termin yang belum go-live ikut dihitung. | |
| 3 | Bolehkah estimasi hari kerja berjumlah 0? | |
| 4 | Apakah satu peran bisa diisi beberapa orang, misalnya dua PM Head? Saat ini notifikasi mereka dipakai bersama. | |

---

## Template Berita Acara UAT

**BERITA ACARA USER ACCEPTANCE TESTING**
**Aplikasi Monitoring Change Request**

Nomor: ______________________

Pada hari ______________, tanggal ______________, bertempat di ______________________, telah dilaksanakan User Acceptance Testing aplikasi Monitoring Change Request versi ______________ pada alamat ______________________.

**Hasil pengujian**

| Peran | Jumlah skenario | Sesuai | Tidak sesuai | Nama penguji |
|---|---|---|---|---|
| Admin | 5 | | | |
| Klien | 6 | | | |
| Project Manager | 6 | | | |
| PM Head | 6 | | | |
| Presales | 5 | | | |
| **Total** | **28** | | | |

**Temuan yang harus diperbaiki**

| No | Skenario | Uraian | Penanggung jawab | Target selesai |
|---|---|---|---|---|
| | | | | |
| | | | | |
| | | | | |

**Kesimpulan** (pilih satu)

- [ ] Diterima
- [ ] Diterima dengan catatan, temuan di atas diperbaiki sesuai target
- [ ] Belum diterima, perlu pengujian ulang

| Pihak pengembang | Pihak pengguna | Mengetahui |
|---|---|---|
| Tanda tangan: | Tanda tangan: | Tanda tangan: |
| &nbsp;<br>&nbsp;<br>&nbsp; | | |
| Nama: | Nama: | Nama: |
| Jabatan: | Jabatan: | Jabatan: |
| Tanggal: | Tanggal: | Tanggal: |
