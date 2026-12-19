# Optimasi Kueri

Semua halaman yang diukur menjadi lebih cepat. Perbaikan terbesar datang dari mengubah kueri, bukan dari index: outstanding payment turun dari 7.005 ms menjadi 108 ms setelah paginasi dipindah ke database.

## Cara mengukur

- PostgreSQL 18.6 di laptop pengembang, database terpisah `cr_monitoring_bench`.
- Data sintetis: 20.000 CR, 22.246 invoice, 100.000 riwayat, 60.000 notifikasi, 600 proyek, 200 klien.
- Waktu kueri adalah median lima kali `EXPLAIN (ANALYZE, BUFFERS)`. Waktu halaman adalah median tiga permintaan.
- Uji tiap index memakai median tujuh kali, sehingga angkanya sedikit berbeda dari tabel lain.
- Data asli jauh lebih sedikit, jadi selisih pada data asli belum terasa. Angka ini menggambarkan kondisi saat data bertambah.

## Waktu halaman

| Halaman | Sebelum | Sesudah | Jumlah kueri |
|---|---|---|---|
| Daftar CR, PM Head | 179 ms | 31 ms | 15 menjadi 8 |
| Daftar CR, klien | 177 ms | 19 ms | 16 menjadi 9 |
| Daftar CR, filter status | 183 ms | 39 ms | 15 menjadi 8 |
| Daftar CR, pencarian | 224 ms | 116 ms | 15 menjadi 8 |
| Outstanding payment | 7.005 ms | 108 ms | 18 menjadi 9 |
| Outstanding payment, pencarian | 548 ms | 417 ms | 18 menjadi 9 |
| Dashboard PM Head | 4.290 ms | 138 ms | 12 tetap 12 |
| Dashboard klien | 110 ms | 29 ms | 9 tetap 9 |
| Detail CR, presales | 179 ms | 46 ms | 28 menjadi 18 |
| Master proyek | 116 ms | 54 ms | 17 menjadi 13 |

## Perubahan kueri

| Masalah | Perbaikan |
|---|---|
| Outstanding payment memuat semua invoice ke satu halaman (HTML 60 MB) | `LIMIT` dan `OFFSET` di database |
| Empat kartu outstanding memakai empat kueri | Satu kueri dengan agregasi bersyarat |
| Dashboard memuat semua CR ke PHP lalu menghitungnya | `GROUP BY` di database |
| Jumlah notifikasi dihitung sampai empat kali per halaman | Dihitung sekali di layout |
| Master proyek memuat semua CR hanya untuk menghitung jumlahnya | `withCount` |
| Pencarian membedakan huruf besar dan kecil (`LIKE`) | `ILIKE`, dengan index trigram |

**N+1:** relasi pada daftar sudah dimuat dengan eager loading. Agar tidak muncul lagi, `Model::preventLazyLoading` aktif saat test, sehingga relasi yang dimuat satu per satu membuat test gagal.

## Hasil EXPLAIN ANALYZE

### Daftar CR

```sql
SELECT * FROM change_requests WHERE status <> 'draft'
ORDER BY created_at DESC, id DESC LIMIT 10;
```

Kueri awal belum memiliki `id` pada pengurutan. Kolom itu ditambahkan agar urutan antarhalaman selalu tetap.

Sebelum, 31,557 ms (membaca seluruh tabel lalu mengurutkan):

```text
Limit (actual time=31.516..31.521 rows=10)
  Buffers: shared hit=2223
  -> Sort (top-N heapsort, Memory: 46kB)
     -> Seq Scan on change_requests (actual time=0.010..17.394 rows=18745)
        Rows Removed by Filter: 1255
```

Sesudah, 0,031 ms (berhenti setelah 10 baris):

```text
Limit (actual time=0.011..0.015 rows=10)
  Buffers: shared hit=4
  -> Index Scan Backward using change_requests_created_at_id_index (rows=10)
     Rows Removed by Filter: 1
```

Penghitungan total untuk paginasi turun dari 18,428 ms menjadi 5,284 ms lewat Index Only Scan pada `change_requests_status_index`. Untuk klien, pengambilan data turun dari 16,119 ms menjadi 0,055 ms lewat `(client_id, created_at)`.

### Outstanding payment

Sebelum, 329,668 ms: 22.246 invoice diurutkan dan semuanya dikirim ke aplikasi.

Sesudah, 37,201 ms:

```text
Limit (actual time=37.138..37.145 rows=10)
  Buffers: shared hit=318
  -> Sort (top-N heapsort, Memory: 27kB)
     -> Seq Scan on invoices (actual time=0.010..15.593 rows=22246)
```

Seq Scan masih dipakai karena hampir semua invoice lolos filter. Kartu ringkasan turun dari empat kueri (total 53,1 ms) menjadi satu kueri (19,765 ms).

### Ringkasan dashboard PM Head

Sebelum, 36,092 ms di database, tetapi 18.745 baris dikirim ke PHP dan halaman butuh 4.290 ms.

Sesudah, jumlah per status 29,677 ms dan hanya 13 baris yang dikirim:

```text
HashAggregate (actual time=29.531..29.539 rows=13)
  Group Key: lower(status)
  Buffers: shared hit=20
  -> Index Only Scan using change_requests_status_index (rows=18745)
```

Total waktu kueri dashboard masih sekitar 125 ms, karena tren CR selesai (36,952 ms) dan batal (34,556 ms) tetap membaca seluruh tabel.

### Pencarian daftar CR

| Tahap | Hitung total | Ambil 10 baris | Halaman |
|---|---|---|---|
| `LIKE` (awal) | 58,289 ms | 57,029 ms | 224 ms |
| `ILIKE` tanpa index | 375,061 ms | 371,643 ms | 846 ms |
| `ILIKE` dengan index trigram | 2,878 ms | 65,621 ms | 116 ms |

Index trigram baru terpakai setelah pencocokan proyek dan klien diubah dari `EXISTS` menjadi `ANY (ARRAY(SELECT ...))`. Dengan `EXISTS`, PostgreSQL tidak bisa menggabungkan index (BitmapOr) dan tetap membaca seluruh tabel.

## Index yang ditambahkan

Tiap index diuji terpisah di dalam transaksi yang dibatalkan. Semuanya ada di migrasi `0001_01_01_000017`.

| Index | Kueri yang diuji | Sebelum | Sesudah |
|---|---|---|---|
| `change_requests (created_at, id)` | Daftar CR halaman pertama | 28,09 ms | 0,08 ms |
| `change_requests (client_id, created_at)` | Daftar CR klien | 16,57 ms | 0,06 ms |
| `change_requests (project_id)` | Jumlah CR per proyek | 90,06 ms | 0,52 ms |
| `change_requests (status)` | Jumlah CR berstatus UAT dan SIT | 20,02 ms | 0,94 ms |
| `change_requests (tanggal_pengajuan)` | Tren tujuh hari | 34,34 ms | 0,13 ms |
| `invoices (change_request_id)` | Invoice satu CR | 5,89 ms | 0,02 ms |
| `change_request_status_histories (change_request_id)` | Riwayat satu CR | 16,25 ms | 0,03 ms |
| `notifications (user_id, created_at)` dan `(target_role, created_at)` | Jumlah notifikasi belum dibaca | 11,95 ms | 0,87 ms |
| Trigram pada `judul`, `kode_cr`, `deskripsi` | Hitung hasil pencarian | 378,48 ms | 2,84 ms |

Unique constraint pada `kode_cr`, `kode_proyek`, dan `invoice_number` serta index `kode_cr` di tabel riwayat sudah ada sejak awal.

## Index yang ditolak

| Index | Alasan |
|---|---|
| `invoices (payment_status, planned_payment_date)` | Tidak dipakai halaman outstanding bawaan (84,39 ms menjadi 93,02 ms, selisihnya variasi pengukuran) maupun kartu ringkasan |

## Batasan

- Index trigram memakai sekitar 8 MB pada data uji dan sedikit memperlambat penyimpanan CR. Kata kunci di bawah tiga huruf tidak terbantu.
- Pencarian outstanding payment (417 ms) belum memakai index karena syaratnya tersebar di tiga tabel.
- Kata kunci yang cocok dengan hampir semua CR tetap membaca seluruh tabel saat menghitung total.
