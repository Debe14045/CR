# Laporan & Dokumentasi Pencatatan Bug — Aplikasi Monitoring Change Request (ITPI)

- **Nama Aplikasi:** Monitoring Change Request (CR Manager)
- **Repository / Branch:** `main` (commit `cadaa82` + hotfix lokal)
- **Lingkungan Pengujian:** PHP 8.2.35 • Laravel 12.67.0 • PostgreSQL (`cr_monitoring` / `127.0.0.1:5432`)
- **Tanggal Penyusunan:** 14 Desember 2026
- **Tujuan Dokumen:** Mencatat hasil temuan bug aktif dari audit kode & pengujian sistem, serta menyediakan format standar pencatatan bug untuk tim pengembang/QA.

---

## 1. Ringkasan Statistik Bug

| Severity | Open | Fixed | Total |
| :--- | :---: | :---: | :---: |
| **Critical** (Keamanan / Akses Data) | 1 | 0 | 1 |
| **High** (Error 500 / Data Tidak Tampil / Hilang) | 4 | 1 | 5 |
| **Medium** (Alur Bisnis / Fitur Belum Lengkap) | 2 | 0 | 2 |
| **Low** (Test Suite / Sinkronisasi Kode) | 1 | 0 | 1 |
| **Total** | **8** | **1** | **9** |

---

## 2. Daftar Ringkas Temuan Bug

| ID Bug | Judul Singkat | Modul / Role | Severity | Status |
| :--- | :--- | :--- | :---: | :---: |
| **BUG-001** | SQL Error `column "pic_sales" does not exist` di `/profile` | Auth / PM | High | **Fixed** |
| **BUG-002** | Middleware `role` tidak dipasang di `routes/web.php` & tanpa cek kepemilikan CR (IDOR) | Security / Semua Role | Critical | **Open** |
| **BUG-003** | Form Ubah Password pada Profile mengarah ke method `AuthController@profile` | Profile / Semua Role | High | **Open** |
| **BUG-004** | Nama Project, Dokumen CR PDF, & Solution Paper tidak tampil di Detail CR / Presales | CR Detail / Client, PM, Presales | High | **Open** |
| **BUG-005** | Input `CR Owner` pada form Ajukan/Edit CR tidak tersimpan ke database | Pengajuan CR / Client & PM | High | **Open** |
| **BUG-006** | Menu Outstanding Payment PM Head masih menampilkan data dummy hardcoded | PM Head / Keuangan | High | **Open** |
| **BUG-007** | Submit Quotation Presales belum dibatasi approval PMH & menimpa `biaya_pengerjaan` | Presales / Quotation | Medium | **Open** |
| **BUG-008** | Route Export PDF CR masih berupa stub (belum menghasilkan file PDF) | Laporan / Export | Medium | **Open** |
| **BUG-009** | PHPUnit Feature Tests gagal karena masih memakai skema DB & route lama | Automated Testing | Low | **Open** |

---

## 3. Detail Laporan Bug

### BUG-001 — Error SQL `Undefined column: pic_sales` saat PM membuka `/profile`
- **Severity:** High
- **Status:** **Fixed** (Sudah diperbaiki pada [AuthController.php](file:///c:/laragon/www/monitoring%20cr/app/Http/Controllers/AuthController.php#L94-L110))
- **Modul / Role:** Profile (`GET /profile`) — Role PM
- **Lokasi File:** `app/Http/Controllers/AuthController.php` (baris 94–110)
- **Deskripsi Masalah:** Saat user role `pm` membuka halaman profil, query mengambil `$recentCRs` menggunakan kolom `pic_sales` dan `owner_cr` yang sudah dihapus pada skema tabel `change_requests` terbaru.
- **Langkah Reproduksi:**
  1. Login menggunakan akun role `pm`.
  2. Klik menu **Profile** (`GET /profile`).
  3. Terjadi `Internal Server Error`: `SQLSTATE[42703]: column "pic_sales" does not exist`.
- **Perbaikan yang Diterapkan:** Query diganti menggunakan relasi `pm_id`, `pms` (`change_request_pm`), `project` (`pm_id` / `pms`), dan `user_id`, lalu diverifikasi berhasil merender untuk kelima role.

---

### BUG-002 — Middleware `role` Tidak Diterapkan & Tidak Ada Pengecekan Kepemilikan Data (IDOR)
- **Severity:** **Critical**
- **Status:** **Open**
- **Modul / Role:** Routing & Authorization — Semua Role
- **Lokasi File:**
  - `bootstrap/app.php` (baris 15–17)
  - `app/Http/Middleware/RoleMiddleware.php` (baris 11–32)
  - `routes/web.php` (baris 31–399)
  - `app/Http/Controllers/ChangeRequestController.php` (baris 489–748)
  - `app/Http/Controllers/InvoiceController.php` (baris 70–149)
- **Deskripsi Masalah:**
  - Alias middleware `'role' => RoleMiddleware::class` sudah dibuat di `bootstrap/app.php`, namun **tidak satu pun** grup route di `routes/web.php` yang memakainya (hanya memakai `middleware(['auth'])`).
  - Akibatnya, user dengan role `client` tetap mendapat status `200 OK` saat mengakses `/admin/*`, `/pm/*`, `/pmh/*`, maupun `/presales/*` (terbukti pada kegagalan tes `PresalesFeatureTest > client cannot access presales dashboard`).
  - Endpoint mutasi (`approve-pmh`, `pmh/review/{id}/decision`, `quotation`, `update-status`, `invoices/documents`, `destroy`, `edit`, `update`) serta `GET /change-requests/export/excel` (`ChangeRequest::all()`) juga tidak memvalidasi role maupun kepemilikan `client_id`.
- **Dampak:** User dari perusahaan klien A dapat melihat/mengubah/menghapus CR milik klien B, mengekspor seluruh data CR sistem, atau memicu aksi persetujuan PM/PMH/Presales secara langsung via URL/POST request.
- **Rekomendasi Perbaikan:**
  1. Terapkan middleware `role:...` pada masing-masing prefix route (`admin`, `pm`, `pmh`, `presales`, `client`).
  2. Tambahkan Policy atau pengecekan otorisasi di setiap method `ChangeRequestController`, `InvoiceController`, dan closure route pada `routes/web.php`.
  3. Filter query pada `GET /change-requests/export/excel` sesuai hak akses role/klien.

---

### BUG-003 — Form Ubah Password pada Halaman Profile Tidak Berfungsi
- **Severity:** **High**
- **Status:** **Open**
- **Modul / Role:** Profile / Keamanan Akun — Semua Role
- **Lokasi File:**
  - `routes/web.php` (baris 380)
  - `resources/views/client/profile.blade.php` (baris 85)
  - `app/Http/Controllers/AuthController.php` (baris 79)
- **Deskripsi Masalah:** Route `POST /profile/password` (`name('profile.password')`) diarahkan ke `[AuthController::class, 'profile']`. Method `profile()` hanya melakukan query data profil dan merender ulang view `client.profile`, tanpa validasi password lama maupun menyimpan password baru ke database.
- **Langkah Reproduksi:**
  1. Buka `/profile`.
  2. Isi form Ubah Password pada kartu Security lalu submit (`POST /profile/password`).
  3. Halaman hanya memuat ulang profil dan password akun tidak berubah.
- **Rekomendasi Perbaikan:** Buat method khusus (misalnya `AuthController@updatePassword`) yang memvalidasi `current_password`, menyimpan `Hash::make($newPassword)`, dan mengembalikan pesan flash sukses/error.

---

### BUG-004 — Nama Project, Dokumen CR, dan Solution Paper Tidak Tampil di Detail CR & Review Presales
- **Severity:** **High**
- **Status:** **Open**
- **Modul / Role:** Detail CR (`cr/show`), Daftar Semua CR (`cr/index`), Review Presales (`presales/review`)
- **Lokasi File:**
  - `resources/views/cr/show.blade.php` (baris 78, 86–87, 370–384)
  - `resources/views/presales/review.blade.php` (baris 46, 50–62, 411–440)
  - `resources/views/cr/index.blade.php` (baris 742)
- **Deskripsi Masalah:**
  - View `cr/show.blade.php` dan `presales/review.blade.php` masih membaca atribut skema lama seperti `$changeRequest->proyek_terkait`, `$changeRequest->google_drive_url`, `$changeRequest->lampiran_pengajuan`, `$changeRequest->solution_paper_url`, serta relasi `$changeRequest->solutionPaper` (yang tidak ada di `App\Models\ChangeRequest`).
  - Padahal `ChangeRequestController@store` dan `storeAnalysis` menyimpan relasi `project_id` serta file path ke kolom **`dokumen_cr`** dan **`solution_paper_file`**.
  - Pada tabel Semua CR (`cr/index.blade.php:742`), subtitle proyek memakai `$cr->proyek_terkait ?: ($cr->category ?: 'Authentication')`, sehingga seluruh baris CR selalu menampilkan teks `'Authentication'`.
- **Dampak:** Nama Project tampil `-`, dokumen PDF CR dan PDF Solution Paper yang sudah diunggah tidak terlihat/tidak bisa diunduh dari halaman detail CR dan Presales.
- **Rekomendasi Perbaikan:** Perbarui view untuk membaca `$changeRequest->project?->nama_proyek`, `Storage::url($changeRequest->dokumen_cr)` (atau route `change-requests.initial-file`), dan `Storage::url($changeRequest->solution_paper_file)`.

---

### BUG-005 — Field `CR Owner` pada Form Ajukan / Edit CR Tidak Tersimpan ke Database
- **Severity:** **High**
- **Status:** **Open**
- **Modul / Role:** Pengajuan & Edit CR — Role Client & PM
- **Lokasi File:**
  - `resources/views/cr/create.blade.php` (baris 183–184, 438–439)
  - `app/Http/Controllers/ChangeRequestController.php` (baris 188, 238–273, 382, 420–453)
  - `app/Models/ChangeRequest.php` (baris 17–50)
  - `database/migrations/0001_01_01_000006_create_changerequest_table.php`
- **Deskripsi Masalah:** Form input `name="cr_owner"` wajib diisi (`required`) dan divalidasi di controller, namun tabel `change_requests` dan properti `$fillable` pada model `ChangeRequest` tidak memiliki kolom `cr_owner` maupun `owner_cr`. Nilai input otomatis terbuang saat `create()` / `update()`.
- **Dampak:** Nama CR Owner yang diinput user hilang setelah disimpan, dan ketika membuka Edit Draft kolom CR Owner kembali kosong.
- **Rekomendasi Perbaikan:** Tambahkan migrasi kolom `cr_owner` (atau `owner_cr`) ke tabel `change_requests`, masukkan ke `$fillable`, dan petakan nilainya di `ChangeRequestController@store` dan `update` serta tampilkan pada `cr/show`, `pmhead/review`, dan `presales/review`.

---

### BUG-006 — Menu Outstanding Payment PM Head Masih Menggunakan Data Dummy Hardcoded
- **Severity:** **High**
- **Status:** **Open**
- **Modul / Role:** PM Head — Outstanding Payment & Export CSV
- **Lokasi File:** `routes/web.php` (baris 98–213)
- **Deskripsi Masalah:** Route `/pmh/outstanding-payment` dan `/pmh/outstanding-payment/export` masih mengembalikan array statis `$mockPayments` (`PT Delta Solusi`, `PT Maju Bersama`, `01 Feb 2024`, Rp 50.000.000) dan sama sekali tidak membaca data invoice/pembayaran aktual dari tabel `invoices` atau `change_requests`.
- **Dampak:** PM Head melihat data fiktif, bukan status tagihan/termin yang benar-benar ada di database.
- **Rekomendasi Perbaikan:** Pindahkan logika ke controller dan lakukan query nyata pada model `Invoice::with('changeRequest.client')` untuk metrik tagihan, filter tabel, dan export CSV.

---

### BUG-007 — Quotation Presales Belum Memvalidasi Approval PM Head & Menimpa `biaya_pengerjaan`
- **Severity:** **Medium**
- **Status:** **Open**
- **Modul / Role:** Presales Quotation & Persetujuan Klien
- **Lokasi File:**
  - `app/Http/Controllers/ChangeRequestController.php` (baris 610–626)
  - `resources/views/presales/review.blade.php` (baris 574, 673–707)
  - `routes/web.php` (baris 343–346)
- **Deskripsi Masalah:**
  1. `ChangeRequestController@storeQuotation` tidak memeriksa `$changeRequest->isPmhApproved()` sebelum menyimpan quotation dan langsung memindahkan status menjadi `'development'`.
  2. Input hidden `<input type="hidden" name="biaya_pengerjaan" id="formBiayaPengerjaan" value="0">` di `presales/review.blade.php` selalu mengirim `0` saat form quotation disubmit.
  3. Field jadwal & pengiriman quotation (`Tanggal Dibuat`, `Berlaku Sampai`, `Metode Pengiriman`, `Tujuan Pengiriman`) di `presales/review.blade.php` tidak memiliki atribut `name` dan belum memiliki kolom penyimpanan di database sehingga nilainya hilang setelah reload.
- **Rekomendasi Perbaikan:** Tambahkan guard `isPmhApproved()` di `storeQuotation()`, perbaiki sinkronisasi nilai `biaya_pengerjaan` / `harga_penawaran`, dan tentukan apakah metadata tanggal/tujuan pengiriman quotation perlu disimpan ke kolom baru di `change_requests`.

---

### BUG-008 — Fitur Export PDF Change Request Belum Diimplementasikan (Stub)
- **Severity:** **Medium**
- **Status:** **Open**
- **Modul / Role:** Laporan / Export (`GET /change-requests/export/pdf`)
- **Lokasi File:** `routes/web.php` (baris 370–372)
- **Deskripsi Masalah:** Mengakses `GET /change-requests/export/pdf` hanya melakukan redirect kembali dengan pesan `'Laporan PDF sedang disiapkan.'` tanpa menghasilkan unduhan file PDF.
- **Rekomendasi Perbaikan:** Implementasikan generator PDF (misalnya menggunakan `barryvdh/laravel-dompdf` jika paket tersedia, atau hapus/nonaktifkan tombol sementara jika belum siap).

---

### BUG-009 — Automated Test Suite (`php artisan test`) Tidak Sinkron dengan Skema & Route Terbaru
- **Severity:** **Low** (Dampak QA / CI)
- **Status:** **Open**
- **Lokasi File:**
  - `tests/Feature/ClientFigmaAlignmentTest.php`
  - `tests/Feature/ChangeRequestFeatureTest.php`
  - `tests/Feature/PresalesFeatureTest.php`
  - `tests/Feature/AllPagesAuditTest.php`
- **Deskripsi Masalah:** Mayoritas feature test masih membuat record `ChangeRequest` dengan kolom lama (`klien`, `proyek_terkait`, tanpa `client_id` & `project_id`) sehingga gagal dengan error `NOT NULL constraint failed: change_requests.client_id`, serta masih menembak route lama (`/pm-head/*`, `/presales/notifikasi`) yang kini berubah menjadi `/pmh/*` dan `/presales/notifications`.
- **Rekomendasi Perbaikan:** Perbarui test suite agar menggunakan `Client` dan `Project` valid sesuai skema migrasi terkini serta route name terbaru.

---

## 4. Template Pencatatan Bug Baru (Log Sheet)

Gunakan format di bawah ini untuk mencatat bug baru yang ditemukan selama pengujian manual maupun otomatis:

### A. Tabel Ringkasan Bug Baru

| ID Bug | Tanggal | Pelapor | Modul / Halaman | Role Terdampak | Ringkasan Masalah | Severity | Status | PIC / Assignee |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: | :---: | :--- |
| BUG-010 | YYYY-MM-DD | Nama | Contoh: `/change-requests/create` | Client | *(Isi ringkasan singkat)* | High | Open | Nama Dev |

### B. Formulir Detail Bug (Salin per Temuan Baru)

```markdown
### BUG-XXX — [Judul Singkat Bug]
- **Tanggal Ditemukan:** YYYY-MM-DD
- **Pelapor:** [Nama Tester / User]
- **Environment:** [Local / Staging / Production] • [Browser & OS]
- **Role Akun:** [Client / PM / PM Head / Presales / Admin]
- **URL / Endpoint:** [Contoh: GET /change-requests/1]
- **Severity:** [Critical / High / Medium / Low]
- **Status:** [Open / In Progress / Resolved / Verified / Won't Fix]

**Deskripsi Masalah:**
[Jelaskan gejala error atau perilaku yang tidak sesuai.]

**Langkah Reproduksi:**
1. Login sebagai role [...]
2. Buka halaman [...]
3. Lakukan aksi [...]

**Hasil Aktual (Actual Result):**
[Apa yang terjadi saat ini / pesan error / screenshot.]

**Hasil yang Diharapkan (Expected Result):**
[Perilaku sistem yang seharusnya terjadi.]

**Catatan Teknis / Lokasi Kode (Opsional):**
- File: `path/to/file.php` (baris ...)
- Catatan Fix / Commit: `...`
```

---

## 5. Panduan Klasifikasi Severity & Status

- **Critical:** Celah keamanan (akses lintas role/klien tanpa izin), kehilangan data permanen, atau aplikasi crash total di fitur utama.
- **High:** Error 500 pada halaman/fitur penting, data tidak tersimpan, atau tombol utama tidak berfungsi tanpa workaround.
- **Medium:** Perilaku bisnis kurang tepat, validasi kurang lengkap, atau fitur pendukung (seperti export) belum berjalan.
- **Low:** Masalah tampilan minor (typo, perataan UI), atau ketidaksinkronan test/dokumentasi.

**Alur Status:** `Open` → `In Progress` → `Fixed / Resolved` → `Verified (QA Passed)` / `Reopened`.
