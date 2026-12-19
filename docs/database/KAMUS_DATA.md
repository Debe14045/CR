# Kamus Data

Skema PostgreSQL hasil migrasi `0001_01_01_000000` sampai `0001_01_01_000017`.

- **PK**: primary key. **FK**: foreign key. **UK**: unique.
- **RESTRICT**: baris induk tidak bisa dihapus selama masih dirujuk.
- **CASCADE**: baris ikut terhapus bersama induknya.
- **SET NULL**: baris tetap ada, rujukannya dikosongkan.

## clients

Master. Perusahaan klien.

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `company` | varchar(255) | Tidak | - | - | Nama perusahaan |
| `nickname` | varchar(255) | Ya | - | - | Singkatan perusahaan |
| `address` | text | Ya | - | - | Alamat kantor |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |
| `updated_at` | timestamp | Ya | - | - | Waktu terakhir diubah |

## client_pics

Master. Kontak (PIC) milik klien.

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `client_id` | bigint | Tidak | - | FK ke clients, CASCADE | Klien pemilik kontak |
| `user_id` | bigint | Ya | - | FK ke users, SET NULL | Akun login PIC, kosong bila tidak punya akun |
| `role_type` | varchar(255) | Tidak | - | - | Bidang PIC: marketing, procurement, it |
| `name` | varchar(255) | Tidak | - | - | Nama PIC |
| `email` | varchar(255) | Tidak | - | - | Email PIC |
| `phone` | varchar(255) | Ya | - | - | Nomor telepon PIC |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |
| `updated_at` | timestamp | Ya | - | - | Waktu terakhir diubah |

CHECK:

- `client_pics_role_type_check`: `role_type IN (marketing, procurement, it)`

## projects

Master. Proyek milik klien.

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `client_id` | bigint | Tidak | - | FK ke clients, CASCADE | Klien pemilik proyek |
| `kode_proyek` | varchar(255) | Tidak | - | UK | Kode unik proyek |
| `nama_proyek` | varchar(255) | Tidak | - | - | Nama proyek |
| `deskripsi` | text | Ya | - | - | Lingkup pekerjaan |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |
| `updated_at` | timestamp | Ya | - | - | Waktu terakhir diubah |
| `pm_id` | bigint | Ya | - | FK ke users, SET NULL | PM utama proyek |
| `status` | varchar(20) | Tidak | `'aktif'` | - | aktif, selesai. Proyek selesai tidak menerima CR baru |

CHECK:

- `projects_status_check`: `status IN (aktif, selesai)`

## pegawais

Master. Pegawai internal.

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `user_id` | bigint | Ya | - | FK ke users, SET NULL | Akun login pegawai, kosong bila tidak punya akun |
| `nip` | varchar(255) | Tidak | - | UK | Nomor induk pegawai |
| `name` | varchar(255) | Tidak | - | - | Nama pegawai |
| `email` | varchar(255) | Ya | - | - | Email pegawai |
| `phone` | varchar(255) | Ya | - | - | Nomor telepon |
| `position` | varchar(255) | Ya | - | - | Jabatan |
| `role` | varchar(255) | Tidak | `'pm'` | - | Peran di aplikasi: pm, pmh, presales, admin, non_login |
| `address` | text | Ya | - | - | Alamat domisili |
| `is_active` | boolean | Tidak | `true` | - | Akun aktif atau dinonaktifkan |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |
| `updated_at` | timestamp | Ya | - | - | Waktu terakhir diubah |
| `divisi` | varchar(100) | Ya | - | - | Divisi |
| `departemen` | varchar(100) | Ya | - | - | Departemen |

## users

Master. Akun login semua peran.

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `name` | varchar(255) | Tidak | - | - | Nama akun |
| `email` | varchar(255) | Tidak | - | UK | Email login |
| `email_verified_at` | timestamp | Ya | - | - | Waktu verifikasi email |
| `password` | varchar(255) | Tidak | - | - | Hash password |
| `role` | varchar(255) | Tidak | `'client'` | - | admin, client, pm, pmh, presales |
| `phone` | varchar(255) | Ya | - | - | Nomor telepon |
| `can_act_as_pm` | boolean | Tidak | `false` | - | PM Head yang boleh merangkap PM |
| `password_otp` | varchar(10) | Ya | - | - | Sisa fitur OTP lama, tidak lagi dipakai halaman mana pun |
| `otp_expires_at` | timestamp | Ya | - | - | Sisa fitur OTP lama, tidak lagi dipakai halaman mana pun |
| `remember_token` | varchar(100) | Ya | - | - | Token "ingat saya" |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |
| `updated_at` | timestamp | Ya | - | - | Waktu terakhir diubah |

## project_pm

Relasi. PM yang bertugas di proyek (many-to-many).

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `project_id` | bigint | Tidak | - | FK ke projects, CASCADE | Proyek |
| `pm_id` | bigint | Tidak | - | FK ke users, CASCADE | PM yang bertugas |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |
| `updated_at` | timestamp | Ya | - | - | Waktu terakhir diubah |

Unique gabungan: `(project_id, pm_id)`.

## change_request_pm

Relasi. PM yang bertugas di CR (many-to-many).

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `change_request_id` | bigint | Tidak | - | FK ke change_requests, CASCADE | CR |
| `pm_id` | bigint | Tidak | - | FK ke users, CASCADE | PM yang bertugas |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |
| `updated_at` | timestamp | Ya | - | - | Waktu terakhir diubah |

Unique gabungan: `(change_request_id, pm_id)`.

## change_requests

Transaksi. Pengajuan perubahan beserta hasil verifikasi, approval, dan quotation.

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `kode_cr` | varchar(255) | Tidak | - | UK | Kode unik CR, contoh CR-2026-0001 |
| `user_id` | bigint | Tidak | - | FK ke users, RESTRICT | Pembuat CR |
| `client_id` | bigint | Tidak | - | FK ke clients, RESTRICT | Klien pemilik CR, sama dengan klien proyeknya |
| `project_id` | bigint | Tidak | - | FK ke projects, RESTRICT | Proyek yang diubah |
| `judul` | varchar(255) | Tidak | - | - | Judul CR |
| `prioritas` | varchar(255) | Tidak | `'normal'` | - | normal atau urgent |
| `deskripsi` | text | Tidak | - | - | Detail CR (HTML yang sudah disaring) |
| `alasan` | text | Ya | - | - | Alasan perubahan |
| `catatan_pengajuan` | text | Ya | - | - | Catatan pemohon |
| `tanggal_pengajuan` | date | Tidak | - | - | Tanggal pengajuan |
| `target_selesai` | date | Ya | - | - | Target selesai yang diminta |
| `dokumen_cr` | varchar(255) | Ya | - | - | Path PDF dokumen CR |
| `dokumen_lainnya` | varchar(255) | Ya | - | - | Path dokumen pendukung |
| `solution_paper_required` | boolean | Tidak | `true` | - | Perlu solution paper atau tidak |
| `solution_paper_file` | varchar(255) | Ya | - | - | Path PDF solution paper |
| `mindesk_analisis` | integer | Tidak | `0` | - | Mandays analisis |
| `mindesk_development` | integer | Tidak | `0` | - | Mandays development |
| `mindesk_testing` | integer | Tidak | `0` | - | Mandays testing |
| `catatan_analisis` | text | Ya | - | - | Catatan verifikasi PM |
| `harga_penawaran` | numeric(15,2) | Tidak | `'0'` | - | Harga penawaran (Rp) |
| `biaya_pengerjaan` | numeric(15,2) | Tidak | `'0'` | - | Biaya pengerjaan (Rp) |
| `quotation_file` | varchar(255) | Ya | - | - | Path PDF quotation |
| `pmh_approved_at` | timestamp | Ya | - | - | Waktu disetujui PM Head |
| `pmh_approved_by` | bigint | Ya | - | FK ke users, SET NULL | PM Head yang menyetujui |
| `catatan_approval` | text | Ya | - | - | Catatan persetujuan |
| `catatan_revisi` | text | Ya | - | - | Catatan revisi |
| `reject_reason` | text | Ya | - | - | Alasan penolakan |
| `status` | varchar(255) | Tidak | `'draft'` | - | Tahap alur kerja, contoh draft, diajukan, awaiting_pmh, development, golive |
| `berita_acara_file` | varchar(255) | Ya | - | - | Path berita acara |
| `berita_acara_no` | varchar(255) | Ya | - | - | Nomor berita acara |
| `berita_acara_date` | date | Ya | - | - | Tanggal berita acara (tanggal Go-Live) |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |
| `updated_at` | timestamp | Ya | - | - | Waktu terakhir diubah |
| `pm_id` | bigint | Ya | - | FK ke users, SET NULL | PM utama, disalin dari proyek |
| `cr_owner` | varchar(50) | Ya | - | - | Nama pemilik CR di sisi klien |
| `quotation_date` | date | Ya | - | - | Tanggal quotation |
| `quotation_valid_until` | date | Ya | - | - | Batas berlaku quotation |
| `quotation_delivery_method` | varchar(20) | Ya | - | - | Cara kirim: email, whatsapp, portal |
| `quotation_delivery_target` | varchar(255) | Ya | - | - | Tujuan kirim quotation |

CHECK:

- `change_requests_harga_check`: `(harga_penawaran >= 0) AND (biaya_pengerjaan >= 0)`
- `change_requests_mandays_check`: `(mindesk_analisis >= 0) AND (mindesk_development >= 0) AND (mindesk_testing >= 0)`
- `change_requests_prioritas_check`: `prioritas IN (normal, urgent)`

Index tambahan:

- `change_requests_client_id_created_at_index`: btree (client_id, created_at)
- `change_requests_created_at_id_index`: btree (created_at, id)
- `change_requests_deskripsi_trgm_index`: gin (deskripsi gin_trgm_ops)
- `change_requests_judul_trgm_index`: gin (judul gin_trgm_ops)
- `change_requests_kode_cr_trgm_index`: gin (kode_cr gin_trgm_ops)
- `change_requests_project_id_index`: btree (project_id)
- `change_requests_status_index`: btree (status)
- `change_requests_tanggal_pengajuan_index`: btree (tanggal_pengajuan)

## invoices

Transaksi. Termin penagihan CR.

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `change_request_id` | bigint | Tidak | - | FK ke change_requests, RESTRICT | CR yang ditagih |
| `invoice_number` | varchar(255) | Tidak | - | UK | Nomor unik invoice |
| `term_name` | varchar(255) | Tidak | - | - | Nama termin |
| `percentage` | numeric(5,2) | Tidak | - | - | Persentase dari harga penawaran |
| `nominal` | numeric(15,2) | Tidak | - | - | Nilai tagihan (Rp) |
| `job_description` | text | Ya | - | - | Deliverable termin |
| `invoice_date` | date | Ya | - | - | Tanggal invoice |
| `planned_payment_date` | date | Ya | - | - | Tanggal jatuh tempo |
| `actual_payment_date` | date | Ya | - | - | Tanggal dibayar |
| `payment_status` | varchar(255) | Tidak | `'pending'` | - | pending, paid, cancelled |
| `gr_file` | varchar(255) | Ya | - | - | Path dokumen Goods Receipt |
| `gr_number` | varchar(255) | Ya | - | - | Nomor Goods Receipt |
| `journal_file` | varchar(255) | Ya | - | - | Path bukti pembayaran |
| `journal_number` | varchar(255) | Ya | - | - | Nomor jurnal |
| `ba_file` | varchar(255) | Ya | - | - | Path dokumen invoice |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |
| `updated_at` | timestamp | Ya | - | - | Waktu terakhir diubah |
| `catatan_penagihan` | text | Ya | - | - | Catatan tindak lanjut penagihan PM Head |
| `assisted_by` | bigint | Ya | - | FK ke users, SET NULL | PM Head yang mendampingi penagihan |
| `assisted_at` | timestamp | Ya | - | - | Waktu catatan terakhir disimpan |

CHECK:

- `invoices_nominal_check`: `(nominal >= 0)`
- `invoices_payment_status_check`: `payment_status IN (pending, paid, cancelled)`
- `invoices_percentage_check`: `(percentage >= 0) AND (percentage <= 100)`

Index tambahan:

- `invoices_change_request_id_index`: btree (change_request_id)

## change_request_status_histories

Transaksi. Jejak audit status CR. Hanya bisa ditambah lewat aplikasi.

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `change_request_id` | bigint | Ya | - | FK ke change_requests, SET NULL | CR terkait, menjadi NULL bila CR dihapus |
| `kode_cr` | varchar(255) | Ya | - | - | Salinan kode CR agar riwayat tetap terbaca |
| `from_status` | varchar(255) | Ya | - | - | Status sebelum |
| `to_status` | varchar(255) | Tidak | - | - | Status sesudah, atau "dihapus" |
| `user_id` | bigint | Ya | - | FK ke users, SET NULL | Pelaku, menjadi NULL bila akun dihapus |
| `user_name` | varchar(255) | Ya | - | - | Salinan nama pelaku |
| `user_role` | varchar(255) | Ya | - | - | Salinan peran pelaku saat itu |
| `note` | text | Ya | - | - | Catatan |
| `ip_address` | varchar(45) | Ya | - | - | Alamat IP pelaku |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |

Index tambahan:

- `change_request_status_histories_change_request_id_index`: btree (change_request_id)
- `change_request_status_histories_kode_cr_index`: btree (kode_cr)

## notifications

Transaksi. Notifikasi dalam aplikasi.

| Kolom | Tipe | Null | Default | Key | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | Tidak | otomatis | PK | Nomor unik baris |
| `user_id` | bigint | Tidak | - | FK ke users, CASCADE | Penerima |
| `target_role` | varchar(255) | Ya | - | - | Peran penerima bila untuk satu peran |
| `change_request_id` | bigint | Ya | - | FK ke change_requests, CASCADE | CR terkait |
| `title` | varchar(255) | Tidak | - | - | Judul |
| `message` | text | Tidak | - | - | Isi |
| `type` | varchar(255) | Tidak | `'info'` | - | info, success, warning, danger |
| `category` | varchar(255) | Ya | - | - | Kategori |
| `action_url` | varchar(255) | Ya | - | - | Tautan tujuan |
| `is_read` | boolean | Tidak | `false` | - | Sudah dibaca atau belum |
| `created_at` | timestamp | Ya | - | - | Waktu dibuat |
| `updated_at` | timestamp | Ya | - | - | Waktu terakhir diubah |

Index tambahan:

- `notifications_target_role_created_at_index`: btree (target_role, created_at)
- `notifications_user_id_created_at_index`: btree (user_id, created_at)

## Tabel bawaan Laravel

Tabel ini dikelola framework dan tidak memuat data bisnis.

| Tabel | Isi |
|---|---|
| `sessions` | Sesi login (PK `id`, index `user_id` dan `last_activity`) |
| `password_reset_tokens` | Token reset password (PK `email`) |
| `cache`, `cache_locks` | Cache aplikasi (PK `key`) |
| `jobs`, `job_batches`, `failed_jobs` | Antrean pekerjaan |
| `migrations` | Catatan migrasi yang sudah dijalankan |
