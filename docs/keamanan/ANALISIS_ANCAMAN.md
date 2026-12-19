# Analisis Ancaman Aplikasi Monitoring Change Request

Dokumen ini memetakan ancaman terhadap aplikasi ke konsep 3A (Authentication, Authorization, Accounting) dan OWASP Top 10 2021, lalu menunjukkan kode pengendali dan test yang membuktikannya.

- **Tanggal:** 16 Desember 2026
- **Lingkungan uji:** komputer lokal, database PostgreSQL khusus test
- **Menjalankan test:** `php artisan test --filter=Security`
- **Hak akses per fitur:** [MATRIKS_HAK_AKSES.md](MATRIKS_HAK_AKSES.md)

## 1. Authentication

| Ancaman | OWASP | Pengendalian | Kode | Test |
| :-- | :-- | :-- | :-- | :-- |
| Kebocoran database membuka password | A02 | Password disimpan sebagai hash bcrypt | [User.php](../../app/Models/User.php) `'hashed'` | `test_password_is_hashed_however_it_is_assigned` |
| Password terbaca di log | A09 | Nilai argumen tidak ditulis di stack trace; hash dan token disamarkan sebelum ditulis | [RedactSecrets.php](../../app/Logging/RedactSecrets.php), [AppServiceProvider.php](../../app/Providers/AppServiceProvider.php) `zend.exception_ignore_args` | `test_passwords_never_reach_the_log` |
| Password tersimpan di sesi saat form gagal | A04 | Semua isian bernama password dibuang dari *old input* | [ForgetFlashedPasswords.php](../../app/Http/Middleware/ForgetFlashedPasswords.php) | `test_failed_forms_do_not_keep_passwords_in_the_session` |
| Session fixation | A07 | ID sesi diganti saat login, sesi dihancurkan saat logout | [AuthController.php](../../app/Http/Controllers/AuthController.php) `regenerate()`, `invalidate()` | `test_session_id_changes_on_login_and_session_is_destroyed_on_logout` |
| Penebakan password berulang | A07 | Maksimal 5 gagal per menit per akun + IP, dan 30 per IP | [AuthController.php](../../app/Http/Controllers/AuthController.php) `MAX_ATTEMPTS_PER_ACCOUNT` | `test_login_is_blocked_after_five_failed_attempts`, `test_one_ip_cannot_spray_many_accounts` |
| Pengambilalihan akun lewat reset password | A07 | Token acak, di-hash, sekali pakai, berlaku 60 menit, permintaan dibatasi | [PasswordResetController.php](../../app/Http/Controllers/PasswordResetController.php), [auth.php](../../config/auth.php) `'expire' => 60` | `test_password_can_be_reset_once_with_emailed_token`, `test_password_reset_requests_are_throttled` |
| Penyerang mengetahui email mana yang terdaftar | A07 | Pesan selalu sama; email dikirim setelah respons agar waktunya tidak berbeda | [PasswordResetController.php](../../app/Http/Controllers/PasswordResetController.php) `defer(` | `test_password_reset_does_not_reveal_accounts_and_rejects_bad_tokens` |
| Tautan reset diarahkan ke domain penyerang (header Host palsu) | A05 | Di luar komputer lokal, semua tautan dibentuk dari `APP_URL` | [AppServiceProvider.php](../../app/Providers/AppServiceProvider.php) `useOrigin` | `test_reset_link_uses_app_url_even_when_the_host_header_is_forged` |
| Pegawai nonaktif masih memakai aplikasi | A07 | Login ditolak dan sesi aktif diputus pada permintaan berikutnya | [EnsureAccountIsActive.php](../../app/Http/Middleware/EnsureAccountIsActive.php) | `test_deactivated_employee_cannot_log_in`, `test_deactivated_employee_session_is_ended` |

## 2. Authorization

| Ancaman | OWASP | Pengendalian | Kode | Test |
| :-- | :-- | :-- | :-- | :-- |
| Pengguna membuka fitur peran lain | A01 | Middleware `role:` di semua route setelah login, ditambah policy | [web.php](../../routes/web.php), [RoleMiddleware.php](../../app/Http/Middleware/RoleMiddleware.php) | `test_every_route_enforces_the_access_matrix_for_five_roles` |
| Route baru lupa diberi pemeriksaan akses | A01 | Test gagal bila ada route yang belum masuk matriks | [SecurityAccessControlTest.php](../../tests/Feature/SecurityAccessControlTest.php) | `test_every_route_is_registered_in_the_access_matrix` |
| Klien membuka CR perusahaan lain | A01 | Policy membandingkan perusahaan klien dengan perusahaan CR, hasilnya 403 | [ChangeRequestPolicy.php](../../app/Policies/ChangeRequestPolicy.php) `view` | `test_client_gets_403_on_every_cr_and_invoice_route_of_another_company` |
| Draft terbaca orang lain lewat URL atau ekspor | A01 | Draft internal hanya untuk pembuatnya dan admin | [ChangeRequest.php](../../app/Models/ChangeRequest.php) `scopeVisibleTo` | `test_drafts_are_hidden_from_other_internal_users_on_direct_url_and_export` |
| Hak dua peran berlaku sekaligus, atau peran aktif dipalsukan | A01 | Hak akses mengikuti satu peran aktif; hanya PM Head yang diizinkan merangkap PM yang bisa beralih | [User.php](../../app/Models/User.php) `activeRole` | `test_permissions_follow_the_active_role`, `test_only_eligible_users_can_switch_role`, `test_forged_or_stale_active_role_gives_no_access` |
| Notifikasi orang lain dibaca atau dihapus | A01 | Setiap aksi dibatasi ke notifikasi milik akun atau peran aktifnya | [Notification.php](../../app/Models/Notification.php) `scopeForUser` | `test_notifications_of_other_users_cannot_be_read_changed_or_deleted` |
| ID data ditebak dari perbedaan 404 dan 403 | A01 | Peran diperiksa sebelum data dicari | [app.php](../../bootstrap/app.php) `prependToPriorityList` | `test_missing_records_answer_403_not_404_to_unauthorised_roles` |
| Lampiran dibuka tanpa login lewat `/storage/...` | A01 | Disk privat dan route yang memeriksa policy | [Attachments.php](../../app/Support/Attachments.php) | `test_uploads_are_stored_on_the_private_disk_only`, `test_attachment_download_follows_the_cr_policy`, `test_pages_do_not_link_to_public_storage` |
| Tahap persetujuan dilewati | A04 | Urutan status dikunci dan diperiksa di server | [ChangeRequest.php](../../app/Models/ChangeRequest.php) `canMoveTo` | `test_workflow_steps_cannot_be_bypassed` |

## 3. Validasi dan proteksi web

| Ancaman | OWASP | Pengendalian | Kode | Test |
| :-- | :-- | :-- | :-- | :-- |
| SQL Injection | A03 | Eloquent dan parameter binding; kolom pengurutan dari daftar yang diizinkan | [ChangeRequest.php](../../app/Models/ChangeRequest.php) `scopeSorted`, `scopeSearch` | `test_search_and_login_treat_sql_as_plain_text`, `test_sort_column_outside_the_allowlist_is_ignored` |
| XSS | A03 | Output di-escape Blade; HTML dari editor disaring dengan daftar yang diizinkan | [SafeHtml.php](../../app/Support/SafeHtml.php) | `test_cr_detail_never_outputs_active_content`, `test_unescaped_blade_output_always_passes_a_sanitizer` |
| CSRF | A01 | Token di semua form; logout dan ganti peran hanya lewat POST | [web.php](../../routes/web.php) | `test_csrf_protection_is_active_and_state_changes_need_post`, `test_every_modifying_form_has_a_csrf_token` |
| Mass Assignment | A04 | Controller hanya menyimpan kolom yang disebut satu per satu | [SaveChangeRequestRequest.php](../../app/Http/Requests/SaveChangeRequestRequest.php) `attributesToSave` | `test_client_cannot_escalate_status_via_mass_assignment`, `test_profile_password_form_cannot_change_role` |
| Berkas berbahaya atau terlalu besar | A04 | Jenis diperiksa dari isi berkas, maksimal 5 MB, nama berkas diacak | [app/Http/Requests](../../app/Http/Requests) `mimes:pdf` | `test_dangerous_or_oversized_uploads_are_rejected` |
| Formula injection pada CSV | A03 | Teks yang bisa dibaca sebagai formula diberi awalan kutip tunggal | [Csv.php](../../app/Support/Csv.php) | `test_csv_exports_neutralise_formulas` |
| Pengalihan ke situs lain lewat notifikasi | A01 | Hanya path dan query yang dipakai | [NotificationController.php](../../app/Http/Controllers/NotificationController.php) `localPath` | `test_notification_redirect_never_leaves_the_application` |

## 4. Transmisi dan konfigurasi

| Ancaman | OWASP | Pengendalian | Kode | Test |
| :-- | :-- | :-- | :-- | :-- |
| Penyadapan data | A02 | Pengalihan ke HTTPS (`FORCE_HTTPS`) dan HSTS | [SecureTransport.php](../../app/Http/Middleware/SecureTransport.php), [security.php](../../config/security.php) | `test_https_is_forced_when_enabled` |
| Clickjacking dan penebakan tipe berkas | A05 | `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` | [SecureTransport.php](../../app/Http/Middleware/SecureTransport.php) | `test_session_cookie_and_security_headers_on_https` |
| Pencurian cookie sesi | A05 | `secure`, `http_only`, `SameSite=Lax` | [session.php](../../config/session.php) | `test_session_cookie_and_security_headers_on_https` |
| Halaman error membocorkan kode dan konfigurasi | A05 | `APP_DEBUG` selalu mati di staging dan production; error database diganti pesan umum | [app.php](../../config/app.php) `'debug'` | `test_staging_and_production_configuration_is_secure_by_default`, `test_database_errors_are_not_shown_to_the_user` |

Contoh konfigurasi server ada di [.env.staging.example](../../.env.staging.example).

## 5. Accounting

| Ancaman | OWASP | Pengendalian | Kode | Test |
| :-- | :-- | :-- | :-- | :-- |
| Status CR berubah tanpa jejak | A09 | Dicatat otomatis oleh model: status asal dan tujuan, pelaku, peran, catatan, IP, waktu | [ChangeRequestStatusHistory.php](../../app/Models/ChangeRequestStatusHistory.php) `record` | `test_every_status_change_is_recorded_with_actor`, `test_status_change_records_role_ip_and_time` |
| Status tersimpan tetapi riwayatnya gagal | A09 | Keduanya dalam satu transaksi | [ChangeRequest.php](../../app/Models/ChangeRequest.php) `save` | `test_status_rolls_back_when_history_cannot_be_written` |
| Riwayat diubah atau dihapus | A08 | Ditolak oleh model dan oleh trigger PostgreSQL, termasuk untuk query langsung | [migrasi 000019](../../database/migrations/0001_01_01_000019_make_status_histories_append_only.php) | `test_history_cannot_be_changed_even_when_bypassing_the_model`, `test_history_survives_deletion_and_is_immutable` |

Saat CR atau akun pelaku dihapus, kolom ID di riwayat dikosongkan oleh database. Kode CR, nama, dan peran pelaku tetap tersimpan.

## 6. Risiko yang tersisa

Urut dari yang paling berisiko.

| No | Risiko | OWASP | Tindak lanjut |
| :-- | :-- | :-- | :-- |
| 1 | 103 advisory keamanan pada paket Composer, terbanyak di `laravel/framework` 12.67.0 (1 *critical* menyangkut guard API token, yang tidak dipakai aplikasi ini) | A06 | Jalankan `composer update`, lalu seluruh test dan `composer audit` |
| 2 | Lampiran lama masih berada di folder publik sampai dipindahkan | A01 | `php artisan lampiran:pindah-privat --jalankan` |
| 3 | Aplikasi memakai akun database `postgres` (superuser), yang bisa mematikan trigger riwayat | A05 | Buat akun database khusus dengan hak terbatas |
| 4 | Akun lama dan akun demo mungkin masih memakai password bawaan | A07 | Ganti semua password sebelum aplikasi dibuka untuk umum |
| 5 | Pengguna baru tidak diwajibkan mengganti password awal buatan admin | A07 | Tambahkan kewajiban ganti password saat login pertama |
| 6 | PM Head yang merangkap PM bisa menganalisis lalu menyetujui CR yang sama. Riwayat mencatat perannya, tetapi sistem tidak mencegahnya | A04 | Putuskan apakah penyetuju harus orang yang berbeda |
| 7 | Akun klien tidak punya status nonaktif | A07 | Sementara ini ganti password akunnya, atau tambahkan status nonaktif untuk PIC |
| 8 | Login berhasil dan gagal belum dicatat | A09 | Tambahkan log kejadian login |
| 9 | Belum ada Content-Security-Policy; Bootstrap dan Tailwind dimuat dari CDN tanpa `integrity` | A05, A08 | Pindahkan aset ke build Vite, lalu pasang CSP |
| 10 | Notifikasi bersama untuk PM Head, Presales, atau Admin hilang untuk semua anggota peran bila satu orang menghapusnya | A04 | Simpan status baca dan hapus per pengguna |
| 11 | Berkas yang diunggah tidak dipindai antivirus | A04 | Pasang pemindai di server bila klien luar sering mengunggah berkas |
| 12 | Controller lama yang tidak punya route masih ada di kode (`PasswordController`, `MasterClientController`, `MasterPegawaiController`, `MasterStatusController`) | A05 | Hapus bila dipastikan tidak dipakai |

SSRF (A10) tidak relevan saat ini karena server tidak mengambil data dari URL yang diisi pengguna.
