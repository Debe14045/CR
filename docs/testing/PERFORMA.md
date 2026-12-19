# Hasil Uji Performa

Dengan 20.000 CR, semua halaman yang diukur selesai di bawah 0,6 detik (nilai tengah) bila OPcache aktif. Tanpa OPcache, waktunya sekitar dua kali lipat, jadi **OPcache wajib aktif di staging**.

## Kondisi pengujian

| Hal | Nilai |
|---|---|
| Tanggal | 17 Desember 2026 |
| Prosesor dan memori | Intel Core i5-13420H (12 thread), RAM 32 GB |
| Penyimpanan | SSD NVMe 512 GB |
| Sistem | Windows 11 Home, PHP 8.2.35, PostgreSQL 18.6, Laravel 12.67 |
| Server web | Server bawaan PHP, satu proses |
| Pengaturan | `APP_DEBUG=false`, cache config dan route tidak dipakai |

| Data contoh | Jumlah |
|---|---|
| Change Request | 20.000 (1.255 draft) |
| Invoice | 22.246 |
| Riwayat status | 100.000 |
| Notifikasi | 60.000 |
| Proyek dan klien | 600 dan 200 |
| Akun | 223 |

Setiap halaman dibuka sekali untuk pemanasan, lalu diukur 15 kali lewat HTTP setelah login. Jumlah dan waktu kueri diambil dari satu permintaan yang sama.

## Waktu halaman

| Halaman | Peran | Tanpa OPcache (ms) | Dengan OPcache (ms) | Terlama, dengan OPcache (ms) | Jumlah kueri | Waktu kueri (ms) |
|---|---|---|---|---|---|---|
| Login | - | 508 | 144 | 249 | 3 | 5 |
| Daftar CR | Klien | 668 | 283 | 371 | 11 | 32 |
| Daftar CR | PM | 757 | 243 | 340 | 10 | 20 |
| Daftar CR | PM Head | 646 | 242 | 360 | 10 | 21 |
| Daftar CR, halaman 1000 | PM | 714 | 240 | 454 | 10 | 26 |
| Daftar CR, filter UAT | PM | 560 | 207 | 336 | 10 | 11 |
| Daftar CR, pencarian | PM | - | 297 | 352 | 10 | 30 |
| Dashboard | Klien | 554 | 192 | 239 | 11 | 13 |
| Dashboard | PM | 744 | 365 | 439 | 10 | 142 |
| Dashboard | PM Head | 815 | 399 | 638 | 14 | 63 |
| Dashboard | Presales | 792 | 389 | 429 | 10 | 106 |
| Dashboard | Admin | 595 | 339 | 443 | 25 | 33 |
| Outstanding payment | PM Head | 604 | 374 | 555 | 11 | 106 |
| Outstanding payment, pencarian | PM Head | - | 599 | 687 | 11 | 257 |

Kolom waktu berisi nilai tengah. Pencarian tanpa OPcache dikosongkan karena kata kunci yang dipakai saat itu tidak menemukan data, sehingga tidak bisa dibandingkan.

Proses login (mengirim email dan password) memakan 0,5 sampai 0,7 detik dengan OPcache. Sebagian besar adalah pencocokan hash password, yang memang dibuat lambat untuk menghambat penebakan.

## Ekspor

| Ekspor | Data | Waktu | Memori |
|---|---|---|---|
| CSV daftar CR | Semua CR yang boleh dilihat PM | 2,0 detik | 153 MB |
| CSV outstanding payment | Semua invoice aktif | 5,0 detik | 208 MB |
| PDF satu CR | 1 CR | 0,4 detik | 42 MB |
| PDF laporan CR, sebelum perbaikan T09 | 1.211 CR (status UAT) | Gagal | Melebihi 512 MB |
| PDF laporan CR, sesudah perbaikan T09 | 250 terbaru dari 18.745 | 3,2 detik | 103 MB |

## Kesimpulan

- Waktu kueri hanya sebagian kecil dari waktu halaman. Sisanya adalah PHP memuat framework dan menyusun HTML.
- Kueri terberat adalah pencarian outstanding payment (257 ms) dan tren dashboard PM (142 ms).
- Pasang `memory_limit` minimal 256 MB selama ekspor CSV masih memuat semua data ke memori (T19).

## Batasan

- Angka berasal dari laptop, bukan server staging. Ulangi pengukuran di staging.
- Beban banyak pengguna bersamaan belum diuji, karena server bawaan PHP melayani satu permintaan pada satu waktu.
- Waktu browser memuat gambar dan font dari CDN tidak termasuk.

Penjelasan optimasi kueri dan index ada di [OPTIMASI.md](../database/OPTIMASI.md).
