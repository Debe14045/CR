# Laporan Pengecekan Keamanan: Aplikasi Monitoring Change Request

- **Tanggal:** 15 Desember 2026
- **Cakupan:** route, controller, policy, model, view, konfigurasi, dan dependensi Composer, termasuk perubahan yang belum di-commit
- **Metode:** membaca kode, lalu menguji temuan utama dengan PHPUnit (SQLite in-memory, data asli tidak disentuh)
- **Status:** laporan ini adalah catatan awal. Status terbaru, termasuk SEC-08, SEC-12, dan SEC-16 yang sudah diperbaiki di kode, ada di [ANALISIS_ANCAMAN.md](keamanan/ANALISIS_ANCAMAN.md). Bagian 1 sampai 5 menggambarkan kondisi **sebelum** perbaikan.

## 0. Status sembilan potensi ancaman

Teruji otomatis di `tests/Feature/SecurityHardeningTest.php` dan `tests/Feature/AuthorizationTest.php`.

| No | Potensi ancaman | Status | Pengamanan |
| :-- | :-- | :-- | :-- |
| 1 | Penebakan kata sandi berulang (brute-force) | ✅ | Maksimal 5 percobaan gagal per menit per akun + IP dan 30 per IP; password awal acak; minimal 8 karakter |
| 2 | Pengambilalihan akun melalui pemulihan kata sandi | ✅ | Token acak, di-hash, sekali pakai, berlaku 60 menit; pesan tidak membocorkan email terdaftar; permintaan dibatasi; sesi lama diputus |
| 3 | Akses fitur atau CR di luar kewenangan | ✅ | Middleware role, `ChangeRequestPolicy`, PM dibatasi ke CR yang ditugaskan, urutan status dikunci, tampilan ditentukan dari role akun, sesi akun nonaktif diputus. Sisa: SEC-08 |
| 4 | SQL Injection | ✅ | Eloquent dan parameter binding |
| 5 | Penyisipan skrip berbahaya (XSS) | ✅ | Escape Blade; Detail CR disaring dengan allowlist (`App\Support\SafeHtml`) saat disimpan dan ditampilkan |
| 6 | Permintaan palsu atas nama pengguna (CSRF) | ✅ | Token CSRF di semua form; logout dan ganti role hanya lewat POST |
| 7 | Mass Assignment | ✅ | `$fillable` dan pembatasan kolom di controller |
| 8 | Penyadapan data saat transmisi | ✅ di kode, aktif saat `APP_ENV=production` | HTTP dialihkan ke HTTPS, HSTS, cookie `secure`. Server wajib memiliki sertifikat SSL |
| 9 | Perubahan status CR tanpa jejak | ✅ | Tabel `change_request_status_histories`: status lama/baru, pelaku, waktu, catatan, IP; tetap ada walau CR dihapus |

### Sebelum online

- Ganti password akun lama yang masih memakai `123456`.
- Isi konfigurasi email (`MAIL_*`). Dengan `MAIL_MAILER=log`, tautan reset hanya tertulis di `storage/logs`.
- Set `APP_ENV=production`, `APP_DEBUG=false`, dan `APP_URL=https://domain-anda` (dipakai untuk tautan reset password).
- Jika HTTPS berakhir di reverse proxy, isi `TRUSTED_PROXIES` dengan IP proxy agar tidak terjadi redirect berulang.
- Jalankan `php artisan migrate`.

**Cara memakai keyword:** tekan `Ctrl+Shift+F`, tempel keyword, matikan mode regex. Nomor baris bisa bergeser setelah kode diubah, keyword tidak.

## 1. Ringkasan

| ID | Temuan | Tingkat | Bukti |
| :-- | :-- | :-- | :-- |
| SEC-01 | Script berbahaya bisa disisipkan lewat Detail CR (stored XSS) | **Kritis** | Teruji |
| SEC-02 | Login tidak membatasi percobaan password | **Tinggi** | Teruji |
| SEC-03 | Password default `123456` untuk akun baru | **Tinggi** | Baca kode |
| SEC-04 | Akun yang dinonaktifkan tetap bisa dipakai selama masih login | **Tinggi** | Teruji |
| SEC-05 | Approval PM Head dan quotation bisa dilewati | **Tinggi** | Teruji |
| SEC-06 | Menghapus pegawai ikut menghapus CR dan invoice buatannya | **Tinggi** | Teruji |
| SEC-07 | Dependensi punya 69 advisory keamanan | **Tinggi** | `composer audit` |
| SEC-08 | Dokumen CR bisa dibuka tanpa login jika URL diketahui | **Sedang** | Teruji |
| SEC-09 | Klien bisa melihat tampilan dan angka internal lewat `view_as` | **Sedang** | Teruji |
| SEC-10 | Klien bisa membuat proyek di perusahaan lain | **Sedang** | Teruji |
| SEC-11 | Termin invoice tidak divalidasi, nominal bisa negatif | **Sedang** | Teruji |
| SEC-12 | Judul CR bisa menjadi formula di ekspor Excel/CSV | **Sedang** | Teruji |
| SEC-13 | `per_page` tidak dibatasi | **Rendah** | Teruji |
| SEC-14 | Header keamanan belum ada, CDN tanpa pengaman | **Rendah** | Teruji |
| SEC-15 | Logout dan ganti role bisa lewat GET | **Rendah** | Baca kode |
| SEC-16 | Pesan error database ditampilkan ke admin | **Rendah** | Baca kode |
| SEC-17 | Konfigurasi `.env` belum siap produksi | **Wajib sebelum online** | Baca konfigurasi |

## 2. Keyword per file

| File | Keyword | ID |
| :-- | :-- | :-- |
| `resources/views/cr/create.blade.php` | `{!! old('detail_cr'` | SEC-01 |
| `resources/views/cr/show.blade.php` | `$safeDescHtml =` | SEC-01 |
| | `Storage::url(` | SEC-08 |
| `resources/views/pmhead/review.blade.php` | `$safeKontenHtml =` | SEC-01 |
| | `Storage::url(` | SEC-08 |
| `resources/views/presales/review.blade.php` | `$safeKontenHtml =` | SEC-01 |
| | `Storage::url(` | SEC-08 |
| | `termins_json` | SEC-11 |
| `resources/views/cr/index.blade.php` | `request('view_as')` | SEC-09 |
| `resources/views/layouts/app.blade.php` | `cdn.jsdelivr.net` | SEC-14 |
| `resources/views/auth/login.blade.php` | `cdn.tailwindcss.com` | SEC-14 |
| `resources/views/welcome.blade.php` | `cdn.tailwindcss.com` | SEC-14 |
| `resources/views/admin/pegawai/_form-fields.blade.php` | `DEFAULT_PASSWORD` | SEC-03 |
| `routes/web.php` | `Route::post('/login'` | SEC-02 |
| | `match(['get', 'post']` | SEC-15 |
| `bootstrap/app.php` | `->withMiddleware(` | SEC-04, SEC-14 |
| `app/Http/Middleware/RoleMiddleware.php` | `$user->isRole($role)` | SEC-04 |
| `app/Http/Controllers/AuthController.php` | `Auth::attempt(` | SEC-02 |
| | `min:6` | SEC-03 |
| | `pegawai->is_active` | SEC-04 |
| `app/Http/Controllers/ChangeRequestController.php` | `'status' => 'required\|string\|in:draft` (hapus tanda `\` saat mencari) | SEC-05 |
| | `function storeAnalysis` | SEC-05 |
| | `function approvePmh` | SEC-05 |
| | `function acceptQuotation` | SEC-05 |
| | `'public')` | SEC-08 |
| | `query('view_as'` | SEC-09 |
| | `request('view_as')` | SEC-09 |
| | `Client::first()` | SEC-10 |
| | `Project::first()` | SEC-10 |
| | `termins_json` | SEC-11 |
| | `fputcsv(` | SEC-12 |
| | `input('per_page'` | SEC-13 |
| `app/Http/Controllers/PMHeadController.php` | `function decision` | SEC-05 |
| | `fputcsv(` | SEC-12 |
| `app/Http/Controllers/InvoiceController.php` | `'public')` | SEC-08 |
| `app/Http/Controllers/AdminPegawaiController.php` | `DEFAULT_PASSWORD` | SEC-03 |
| | `min:6` | SEC-03 |
| | `pegawai->user->delete()` | SEC-06 |
| | `input('per_page'` | SEC-13 |
| | `$e->getMessage()` | SEC-16 |
| `app/Http/Controllers/ClientController.php` | `DEFAULT_PASSWORD` | SEC-03 |
| | `min:6` | SEC-03 |
| | `pic->user->delete()` | SEC-06 |
| | `input('per_page'` | SEC-13 |
| | `$e->getMessage()` | SEC-16 |
| `app/Http/Controllers/ProjectController.php` | `input('per_page'` | SEC-13 |
| `app/Policies/ChangeRequestPolicy.php` | `function analyze` | SEC-05 |
| | `function updateStatus` | SEC-05 |
| | `function acceptQuotation` | SEC-05 |
| `app/Models/ChangeRequest.php` | `function isPmhApproved` | SEC-05 |
| `app/Models/User.php` | `DEFAULT_PASSWORD` | SEC-03 |
| `database/migrations/0001_01_01_000006_create_changerequest_table.php` | `onDelete('cascade')` | SEC-06 |
| `database/migrations/0001_01_01_000008_create_invoice_table.php` | `onDelete('cascade')` | SEC-06 |
| `composer.json` | `laravel/framework` | SEC-07 |
| `.env` | `APP_DEBUG` | SEC-17 |
| | `DB_PASSWORD` | SEC-17 |
| | `SESSION_ENCRYPT` | SEC-17 |
| `config/session.php` | `SESSION_SECURE_COOKIE` | SEC-17 |

## 3. Detail dan perbaikan

### SEC-01: Stored XSS di Detail CR (Kritis)
- **Masalah:** saringan HTML memakai `strip_tags` dan regex yang bisa dilewati. `<img src="x"onerror=alert(1)>` (tanpa spasi) dan `<a href=javascript:alert(2)>` (tanpa tanda kutip) lolos ke halaman PM Head, Presales, dan Admin. Form edit tidak menyaring sama sekali, sehingga `<script>` pun tampil mentah.
- **Dampak:** klien bisa mengirim CR berisi script yang berjalan di browser Admin atau PM Head dan bertindak atas nama mereka, misalnya membuat akun admin baru.
- **Perbaikan:** pakai sanitizer berbasis allowlist (misalnya Symfony HtmlSanitizer atau HTMLPurifier) di satu tempat, saat menyimpan dan saat menampilkan. Terapkan di keempat view, dan bersihkan data lama.

### SEC-02: Login tanpa batas percobaan (Tinggi)
- **Masalah:** 50 kali password salah berturut-turut tidak diblokir, dan percobaan berikutnya tetap diproses.
- **Perbaikan:** tambahkan `RateLimiter` per email + IP (misalnya 5 kali per menit), ditambah batas per IP.

### SEC-03: Password default `123456` (Tinggi)
- **Masalah:** jika admin tidak mengisi password, akun dibuat dengan `123456` dan tidak wajib diganti. Digabung SEC-02, akun mudah ditebak. Panjang minimum password juga hanya 6.
- **Perbaikan:** buat password acak per akun, wajibkan ganti password saat login pertama, dan naikkan minimum menjadi 8 atau lebih. Ganti juga password akun lama yang masih memakai default.

### SEC-04: Akun nonaktif masih bisa dipakai (Tinggi)
- **Masalah:** `is_active` hanya dicek saat login. Pegawai yang sudah dinonaktifkan tetap mendapat `200 OK` selama sesinya hidup.
- **Perbaikan:** buat middleware yang mengecek `is_active` di semua route `auth`, lalu logout otomatis. Aktifkan juga `AuthenticateSession` agar sesi lama putus saat password diganti.

### SEC-05: Alur approval bisa dilewati (Tinggi)
- **Masalah:**
  1. PM mana pun bisa mengirim `status=validated`, dan CR dianggap disetujui padahal `pmh_approved_by` kosong.
  2. Klien bisa memindahkan CR dari `validated` ke `development` tanpa quotation (harga masih 0).
  3. Klien bisa memundurkan CR dari `golive` ke `development`.
  4. PM bisa mengirim ulang analisis untuk CR `golive`, sehingga status kembali ke `awaiting_pmh` dan data approval terhapus.
  5. PM yang bukan penanggung jawab CR tetap bisa melakukan aksi di atas.
  6. Approval PM Head tidak mengecek status CR saat ini (dari pembacaan kode).
- **Perbaikan:** buat satu daftar transisi yang sah (status asal, status tujuan, role) dan pakai di semua aksi. `isPmhApproved()` cukup melihat `pmh_approved_at`, setelah data lama dilengkapi. Batasi `analyze` dan `updateStatus` ke PM yang ditugaskan.

### SEC-06: Hapus pegawai ikut menghapus CR (Tinggi)
- **Masalah:** menghapus pegawai menghapus akunnya, lalu `cascade` di database menghapus semua CR dan invoice buatannya. Saat diuji, CR dan invoice tersisa 0. `update()` sudah punya pengaman untuk ini, `destroy()` belum. Menghapus klien juga menghapus seluruh CR-nya.
- **Perbaikan:** tolak penghapusan jika masih ada CR atau proyek dan arahkan ke "nonaktifkan", atau pakai soft delete. Ubah foreign key menjadi `restrict`.

### SEC-07: Dependensi rentan (Tinggi)
- **Masalah:** `composer audit` menemukan 69 advisory di 15 paket, terbanyak `laravel/framework` (32). Yang berlabel critical, `CVE-2026-114509`, menyangkut guard API berbasis token. Aplikasi ini hanya memakai guard `session`, jadi kemungkinan tidak terdampak langsung.
- **Perbaikan:** jalankan `composer self-update`, `composer update`, `php artisan test`, lalu `composer audit` lagi.
- **Belum dicek:** paket npm, karena `package-lock.json` tidak ada.

### SEC-08: Dokumen bisa dibuka tanpa login (Sedang)
- **Masalah:** file CR, solution paper, quotation, invoice, GR, dan berita acara disimpan di disk `public`. URL `/storage/...` membalas `200 OK` tanpa login. Nama file acak sehingga sulit ditebak, tetapi link yang bocor tetap bisa dibuka siapa pun, termasuk mantan pengguna.
- **Perbaikan:** simpan di disk `local` (private), sajikan lewat route yang memanggil policy `view` seperti `initialFile`, ganti semua `Storage::url(`, dan pindahkan file lama.

### SEC-09: `view_as` membocorkan data internal (Sedang)
- **Masalah:** klien yang membuka `/change-requests?view=dashboard&view_as=pmh` melihat statistik CR semua perusahaan. `/change-requests/{id}?view_as=presales` menampilkan halaman review internal untuk CR miliknya. Ini hanya kebocoran tampilan, aksi simpannya tetap ditolak.
- **Perbaikan:** tentukan tampilan dari role user di server, jangan dari parameter URL `view_as` atau `role`.

### SEC-10: Klien bisa membuat proyek di perusahaan lain (Sedang)
- **Masalah:** jika `nama_project` tidak dikenal, proyek baru dibuat di bawah klien pertama di database, sebelum validasi dan cek kepemilikan. CR-nya ditolak, proyek palsunya tetap tersimpan.
- **Perbaikan:** hapus pembuatan proyek/klien otomatis di `store()` dan `update()`, wajibkan `project_id` yang valid.

### SEC-11: Termin tidak divalidasi (Sedang)
- **Masalah:** isi `termins_json` langsung disimpan. Nominal `-999999` diterima.
- **Perbaikan:** validasi tiap termin (`nominal` numerik minimal 0, `deliverable` dibatasi panjangnya), pastikan totalnya sama dengan harga penawaran, dan simpan dalam `DB::transaction`.

### SEC-12: CSV injection (Sedang)
- **Masalah:** judul seperti `=HYPERLINK(...)` masuk apa adanya ke CSV dan bisa dijalankan Excel saat dibuka.
- **Perbaikan:** beri awalan `'` pada nilai yang diawali `=`, `+`, `-`, `@`, tab, atau carriage return.

### SEC-13 sampai SEC-16 (Rendah)
- **SEC-13:** batasi `per_page`, misalnya `min(max($perPage, 1), 100)`.
- **SEC-14:** tambahkan `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, dan CSP. Pasang `integrity` pada Bootstrap dari CDN, dan ganti Tailwind CDN dengan hasil build Vite.
- **SEC-15:** jadikan `/logout` dan `/switch-role` hanya `POST`, dan sesuaikan link yang masih memakai GET.
- **SEC-16:** simpan detail error dengan `report($e)`, tampilkan pesan umum ke pengguna.

### SEC-17: Konfigurasi sebelum online
Nilai saat ini wajar untuk komputer lokal, tetapi wajib diubah di server:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain-anda
LOG_LEVEL=warning
DB_PASSWORD=<password kuat>
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
```

Document root harus mengarah ke folder `public/`, bukan folder proyek.

## 4. Yang sudah aman

- `.env` tidak pernah masuk riwayat Git.
- Password di-hash, dan sesi dibuat ulang setelah login.
- Grup route per role sudah memakai middleware `role:`, dan akses CR dicek lewat `ChangeRequestPolicy`.
- Query mentah (`whereRaw`) memakai parameter binding, tidak ditemukan celah SQL injection.
- Kolom status dan harga tidak bisa diisi lewat form pengajuan CR.
- Upload dibatasi jenis file dan maksimal 5 MB.
- Seluruh 83 tes yang ada lulus.

## 5. Urutan pengerjaan

1. SEC-01, SEC-02, SEC-03, SEC-04: mencegah akun diambil alih
2. SEC-05, SEC-06: melindungi alur bisnis dan data
3. SEC-07, SEC-08, SEC-17: wajib selesai sebelum online
4. SEC-09 sampai SEC-12
5. SEC-13 sampai SEC-16
