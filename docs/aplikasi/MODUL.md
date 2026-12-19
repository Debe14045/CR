# Modul Aplikasi Monitoring Change Request

Dokumen ini untuk developer yang melanjutkan aplikasi: fitur tiap peran, tempat kodenya, dan aturan bisnis yang dijaga server.

## Alur CR

| Tahap di stepper | Status di database | Pelaku | Langkah berikutnya |
|---|---|---|---|
| 1. Diajukan | `draft`, `diajukan` | Klien (atau PM/Admin atas nama klien) | PM memverifikasi |
| 2. Review PM | `awaiting_pm`, `analisa` | PM penanggung jawab | Kirim estimasi mandays ke PM Head |
| 3. Approval PM Head | `awaiting_pmh`; `ditolak` bila dikembalikan | PM Head | Setujui, atau tolak dengan alasan |
| 4. Quotation | `validated`, `quotation` | Presales | Simpan quotation dan termin |
| 5. Development | `development` → `sit` → `uat` → `training` (boleh dilewati) | PM | Naik satu tahap setiap kali |
| 6. Invoice | `golive` → `invoicing` → `selesai` | Presales, Admin | Terbitkan invoice, catat pembayaran |

CR yang ditolak kembali ke PM. PM memperbaiki verifikasi, lalu CR masuk lagi ke PM Head.

## File utama

| Fitur | File | Keyword | Fungsinya |
|---|---|---|---|
| Login | [AuthController.php](../../app/Http/Controllers/AuthController.php) | `Auth::attempt(` | Mencocokkan email dan password |
| Ganti mode PMH ke PM | [AuthController.php](../../app/Http/Controllers/AuthController.php) | `function switchRole` | Mengganti peran aktif tanpa login ulang |
| Draft dan Submit CR | [SaveChangeRequestRequest.php](../../app/Http/Requests/SaveChangeRequestRequest.php) | `function isDraft` | Membedakan isian wajib untuk draft dan submit |
| Simpan pengajuan | [SubmissionService.php](../../app/Services/SubmissionService.php) | `function save` | Menyimpan CR dan lampiran, lalu memberi tahu PM |
| Tahap pada stepper | [ChangeRequest.php](../../app/Models/ChangeRequest.php) | `FLOW_STAGES` | Menentukan nama dan posisi tahap |
| Urutan status | [ChangeRequest.php](../../app/Models/ChangeRequest.php) | `NEXT_STATUSES` | Daftar status berikutnya yang diizinkan |
| Verifikasi PM | [ChangeRequestWorkflowService.php](../../app/Services/ChangeRequestWorkflowService.php) | `function submitAnalysis` | Menyimpan mandays dan meneruskan ke PM Head |
| Keputusan PM Head | [ValidateDecisionRequest.php](../../app/Http/Requests/PMHead/ValidateDecisionRequest.php) | `required_if:action,reject` | Menolak keputusan reject tanpa alasan |
| Ubah status | [ChangeRequestWorkflowService.php](../../app/Services/ChangeRequestWorkflowService.php) | `function updateStatus` | Menahan status yang mundur atau melompat |
| Quotation dan termin | [QuotationService.php](../../app/Services/QuotationService.php) | `function ensureFullyBilled` | Memastikan total termin sama dengan penawaran |
| Nomor invoice | [QuotationService.php](../../app/Services/QuotationService.php) | `function nextInvoiceNumber` | Membuat nomor invoice yang tidak kembar |
| Terbitkan invoice | [InvoiceService.php](../../app/Services/InvoiceService.php) | `function issue` | Mengisi tanggal invoice dan memberi tahu klien |
| Invoice terlindungi | [Invoice.php](../../app/Models/Invoice.php) | `function isProtected` | Mencegah invoice lunas atau terbit ikut terhapus |
| Notifikasi | [ChangeRequestNotifier.php](../../app/Services/ChangeRequestNotifier.php) | `function statusChanged` | Memberi tahu klien setiap status berubah |
| Bahasa ID/EN | [app-i18n.js](../../public/js/app-i18n.js) | `setAppLanguage` | Menerjemahkan teks halaman |
| Hak akses | [ChangeRequestPolicy.php](../../app/Policies/ChangeRequestPolicy.php) | `function view` | Menentukan siapa boleh melihat dan mengubah CR |

## Klien

| Fitur | Route | Controller | View |
|---|---|---|---|
| Dashboard | `client.dashboard` | Closure + `DashboardMetricsService` | `dashboard/client` |
| Ajukan CR | `change-requests.create`, `.store` | `ChangeRequestController@create`, `@store` | `cr/create` |
| Ubah atau hapus draft | `change-requests.edit`, `.update`, `.destroy` | `ChangeRequestController` | `cr/create` |
| Daftar dan draft | `change-requests.index` (`?view=draft`) | `ChangeRequestController@index` | `cr/index` |
| Detail, stepper, alasan tolak | `change-requests.show` | `ChangeRequestController@show` | `cr/show`, `components/cr/stepper` |
| Ekspor PDF CR | `change-requests.export.pdf?id=` | `ChangeRequestController@exportPdf` | `exports/change-request-detail-pdf` |
| Unduh invoice | `invoices.pdf` | `InvoiceController@pdf` | `exports/change-request-invoice` |

Aturan:

- Simpan Draft mewajibkan proyek dan nama CR. Submit juga mewajibkan CR Owner, detail CR, dan target go-live.
- Target go-live tidak boleh sebelum tanggal pengajuan.
- Lampiran berupa PDF maksimal 5 MB, tautan Google Drive/Docs, atau keduanya. Keduanya opsional.
- Proyek harus terdaftar dan milik perusahaan klien. Proyek yang tidak dikenal ditolak, tidak dibuat otomatis.
- CR hanya bisa diubah selama masih draft. Admin dikecualikan.
- Klien bisa mengunduh invoice hanya setelah invoice diterbitkan.

## PM

| Fitur | Route | Controller | View |
|---|---|---|---|
| Dashboard | `pm.dashboard` | Closure + `DashboardMetricsService` | `dashboard/pm` |
| Verifikasi, mandays, solution paper | `change-requests.analysis` | `ChangeRequestController@storeAnalysis` | `cr/show` (tab Verifikasi CR) |
| Pembaruan status | `change-requests.update-status` | `ChangeRequestController@updateStatus` | `cr/show` (tab Status CR) |
| Dev Board | `change-requests.devboard`, `.sequential-status` | `ChangeRequestController@devboard`, `@updateStatus` | `cr/dashboard/devboard` |

Aturan:

- Hanya PM yang ditugaskan pada proyek yang boleh memverifikasi dan mengubah status. Bila proyek belum punya PM, semua PM boleh.
- Solution paper (PDF) wajib bila PM memilih "Butuh Solution Paper: Ya".
- Verifikasi terkunci setelah PM Head menyetujui.
- Status naik satu tahap setiap kali dan tidak bisa mundur. Dari UAT boleh langsung ke Go-Live.
- Go-Live tanpa tanggal berita acara memakai tanggal hari itu.

## PM Head

| Fitur | Route | Controller | View |
|---|---|---|---|
| Dashboard | `pmh.dashboard` | Closure + `DashboardMetricsService` | `dashboard/pmhead` |
| Detail dan keputusan | `pmh.review`, `pmh.decision` | `PMHeadController@review`, `ChangeRequestController@decide` | `pmhead/review` |
| Outstanding payment, CSV, dan bantuan penagihan | `pmh.outstanding-payment`, `.export`, `.assist` | `PMHeadController` | `pmhead/outstanding_payment` |
| Ganti mode PM | `switch.role` | `AuthController@switchRole` | Topbar |

Aturan:

- Keputusan harus berisi pilihan Setujui atau Tolak. Tolak tanpa catatan gagal disimpan.
- Keputusan hanya berlaku pada CR berstatus `awaiting_pmh`. Dua keputusan bersamaan diproses bergantian.
- Dalam mode PM, PM Head tidak bisa memberi approval.

## Presales

| Fitur | Route | Controller | View |
|---|---|---|---|
| Dashboard | `presales.dashboard` | Closure + `DashboardMetricsService` | `dashboard/presales` |
| Quotation dan termin | `change-requests.quotation.save` | `ChangeRequestController@storeQuotation` | `presales/review` (tab Quotation) |
| Terbitkan invoice | `invoices.issue` | `InvoiceController@issue` | `presales/review` (tab Pembayaran) |
| Bukti bayar, dokumen, GR | `invoices.documents.upload`, `.view` | `InvoiceController` | `presales/review` (tab Pembayaran) |

Aturan:

- Quotation hanya bisa disimpan setelah PM Head menyetujui CR.
- Minimal satu termin. Jumlah nominal termin harus sama dengan harga penawaran.
- Persentase termin dan biaya pengerjaan dihitung server. Angka dari browser diabaikan.
- Menyimpan quotation langsung memindahkan CR ke Development. Revisi berikutnya tidak memundurkan status.
- Nomor invoice `INV-<tanggal>-<id CR>-<urutan>` dibuat saat termin disimpan dan unik di database.
- Termin yang sudah diterbitkan, lunas, atau punya dokumen tidak bisa dihapus. Nominal invoice terbit tidak bisa diubah.
- Penerbitan invoice dan pencatatan bayar baru terbuka setelah Go-Live. Satu invoice hanya bisa diterbitkan sekali.
- Invoice lunas hanya bisa dibuka lagi oleh Admin.

Kalkulasi harga dari mandays (overall, resource, rate) belum dibuat karena rumusnya menunggu persetujuan. Saat ini Presales mengetik total harga.

## Admin

| Fitur | Route | Controller | View |
|---|---|---|---|
| Dashboard | `admin.dashboard` | `AdminController@dashboard` | `dashboard/admin` |
| Klien dan akun PIC | `admin.clients.*` | `ClientController` | `admin/clients/*` |
| Pegawai dan akun | `admin.pegawai.*`, `.toggle-status` | `AdminPegawaiController` | `admin/pegawai/*` |
| Proyek klien | `admin.projects.*` | `ProjectController` | `admin/projects/*` |
| Terbitkan invoice | `invoices.issue` | `InvoiceController@issue` | `cr/show` (bagian Invoice Pembayaran) |

Aturan:

- Email login unik tanpa membedakan huruf besar dan kecil.
- Password awal dibuat acak dan ditampilkan sekali.
- Pegawai nonaktif langsung kehilangan akses, termasuk sesi yang sedang berjalan.
- Satu proyek memiliki paling banyak dua PM.
- Proyek berstatus Selesai tidak menerima CR baru. CR yang sudah diajukan tetap berjalan.

## Lintas peran

| Fitur | Cara kerja |
|---|---|
| Notifikasi | Klien diberi tahu setiap status berubah dan saat invoice terbit. PM, PM Head, dan Presales diberi tahu saat giliran mereka. Pelaku tidak menerima notifikasi atas tindakannya sendiri. |
| Riwayat status | Setiap perubahan status tercatat dengan pelaku dan catatannya di `change_request_status_histories`. |
| Lampiran | Disimpan di disk privat lewat `App\Support\Attachments`. Dibuka lewat `change-requests.file` dan `invoices.documents.view`, yang memeriksa hak akses ke CR lebih dulu. |
| Bahasa | Teks halaman ditulis dalam bahasa Indonesia. Pilihan EN disimpan di cookie `itpi_lang`, yang juga dibaca `SetLocale` untuk tanggal dan pesan validasi. Teks baru perlu ditambahkan ke kamus di `app-i18n.js`. |
| Pelanggaran alur | Service melempar `WorkflowException`. Transaksi dibatalkan dan pesannya tampil di halaman sebelumnya. |

## Komponen tampilan

| Komponen | Kegunaan |
|---|---|
| `<x-cr.stepper :cr="$cr" />` | Stepper enam tahap dan alasan penolakan |
| `<x-table-pagination :paginator="$rows" />` | Jumlah data dan navigasi halaman |
| `<x-action-legend :items="['detail', 'edit']" />` | Keterangan ikon aksi di bawah tabel |
| `cr/partials/invoices` | Tabel invoice pada halaman detail |
| `cr/partials/status-history` | Riwayat status |

## Data contoh

Jalankan pada database kosong khusus demo, bukan database kerja. `DEMO_ACCOUNT_PASSWORD` menentukan password kelima akun contoh.

```bash
php artisan migrate
php artisan db:seed --class=UserSeeder
php artisan db:seed --class=DemoDataSeeder
```

Akun contoh: `client@itpi.test`, `pm@itpi.test`, `pmh@itpi.test`, `presales@itpi.test`, `admin@itpi.test`.

Aturan di dokumen ini diuji oleh [WorkflowRulesTest.php](../../tests/Feature/WorkflowRulesTest.php). Tampilan setiap peran ada di folder [screenshots](screenshots/).
