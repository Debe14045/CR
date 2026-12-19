# Matriks Hak Akses

Hak akses lima peran terhadap fitur aplikasi, sesuai route yang terdaftar. Tabel di bagian 3 dibandingkan otomatis dengan route dan aturan akses oleh `SecurityAccessControlTest`, sehingga test gagal bila dokumen ini tertinggal dari kode.

## 1. Ringkasan fitur

| Fitur | Admin | Klien | PM | PM Head | Presales |
| :-- | :-- | :-- | :-- | :-- | :-- |
| Melihat CR | Semua | Milik perusahaannya | Semua yang sudah diajukan, dan draft sendiri | Sama seperti PM | Sama seperti PM |
| Membuat CR | ✅ | Untuk proyek perusahaannya | ✅ | ❌ | ❌ |
| Mengubah dan menghapus CR | ✅ | Selama masih draft | Draft buatannya sendiri | ❌ | ❌ |
| Mengisi analisis dan mandays | ✅ | ❌ | CR yang ditugaskan | ❌ | ❌ |
| Menyetujui atau menolak CR | ❌ | ❌ | ❌ | ✅ | ❌ |
| Mengisi quotation dan termin | ✅ | ❌ | ❌ | ❌ | ✅ |
| Menyetujui quotation | ✅ | CR perusahaannya | ❌ | ❌ | ❌ |
| Memperbarui status pengerjaan | ✅ | ❌ | CR yang ditugaskan | ✅ | ❌ |
| Menerbitkan invoice, mengunggah bukti bayar dan GR | ✅ | ❌ | ❌ | ❌ | ✅ |
| Membuka lampiran CR dan invoice | ✅ | CR perusahaannya | ✅ | ✅ | ✅ |
| Ekspor CSV daftar CR | ✅ | CR perusahaannya | ✅ | ✅ | ✅ |
| Ekspor PDF satu CR | ✅ | CR perusahaannya | ✅ | ✅ | ✅ |
| Ekspor PDF daftar CR | ✅ | ❌ | ✅ | ✅ | ✅ |
| Outstanding payment dan ekspornya | ❌ | ❌ | ❌ | ✅ | ❌ |
| Kelola klien, pegawai, dan proyek | ✅ | ❌ | ❌ | ❌ | ❌ |
| Notifikasi | Milik akun dan perannya | Milik akunnya | Milik akunnya | Milik akun dan perannya | Milik akun dan perannya |
| Profil dan ganti password | Akun sendiri | Akun sendiri | Akun sendiri | Akun sendiri | Akun sendiri |

## 2. Aturan tambahan

- **PM Head yang merangkap PM:** bila diizinkan admin, akun ini bisa beralih lewat menu Ganti Role. Hak akses mengikuti peran aktif: dalam mode PM ia tidak bisa menyetujui CR, dan dalam mode PM Head ia tidak bisa membuka fitur PM. Peran aktif kembali ke PM Head setiap kali login.
- **PM yang ditugaskan:** bila CR belum punya PM penanggung jawab, semua PM boleh menanganinya.
- **Tahap CR tetap berlaku:** peran yang berhak pun ditolak bila CR belum sampai pada tahapnya, misalnya quotation sebelum CR disetujui PM Head.
- **PDF invoice** baru bisa dibuka klien setelah invoice diterbitkan. Sebelum itu jawabannya 404.
- **Akun nonaktif** tidak bisa membuka halaman apa pun. Peran di luar lima peran ini selalu ditolak.

Route tanpa login: `/`, `/login`, `/logout`, `/forgot-password`, `/reset-password`, dan `/up` (pemeriksaan server).

## 3. Semua route setelah login

Contoh kasus: CR berstatus disetujui milik perusahaan klien yang login, dengan PM penanggung jawab. Tanda ✅ berarti lolos pemeriksaan akses, ❌ berarti 403. Pada route ubah dan hapus CR, klien dan PM bertanda ❌ karena CR contoh bukan draft. `/switch-role` bertanda ❌ untuk semua karena membutuhkan izin merangkap PM.

<!-- route:mulai -->
| Metode | Route | Admin | Klien | PM | PM Head | Presales |
| :-- | :-- | :-- | :-- | :-- | :-- | :-- |
| DELETE | `/admin/clients/{client}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| DELETE | `/admin/pegawai/{pegawai}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| DELETE | `/admin/projects/{project}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| DELETE | `/change-requests/{changeRequest}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| DELETE | `/master/clients/{client}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| DELETE | `/master/pegawai/{pegawai}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| DELETE | `/master/projects/{project}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| DELETE | `/notifications/{id}` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/admin/clients/create` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/admin/clients/{client}/edit` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/admin/clients/{client}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/admin/clients` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/admin/dashboard` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/admin/pegawai/create` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/admin/pegawai/{pegawai}/edit` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/admin/pegawai` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/admin/projects/create` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/admin/projects/{project}/edit` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/admin/projects` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/change-requests/create` | ✅ | ✅ | ✅ | ❌ | ❌ |
| GET | `/change-requests/export/excel` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/change-requests/export/pdf` | ✅ | ❌ | ✅ | ✅ | ✅ |
| GET | `/change-requests/{changeRequest}/edit` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/change-requests/{changeRequest}/files/{type}` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/change-requests/{changeRequest}/initial-file` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/change-requests/{changeRequest}` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/change-requests` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/client/dashboard` | ❌ | ✅ | ❌ | ❌ | ❌ |
| GET | `/dashboard` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/dev-board` | ✅ | ❌ | ✅ | ✅ | ❌ |
| GET | `/invoices/{invoice}/documents/{type}` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/invoices/{invoice}/pdf` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/master/clients/create` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/master/clients/{client}/edit` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/master/clients/{client}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/master/clients` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/master/pegawai/create` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/master/pegawai/{pegawai}/edit` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/master/pegawai` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/master/projects/create` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/master/projects/{project}/edit` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/master/projects` | ✅ | ❌ | ❌ | ❌ | ❌ |
| GET | `/notifications/{id}/go` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/notifications` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/pm/dashboard` | ❌ | ❌ | ✅ | ❌ | ❌ |
| GET | `/pmh/change-requests` | ❌ | ❌ | ❌ | ✅ | ❌ |
| GET | `/pmh/dashboard` | ❌ | ❌ | ❌ | ✅ | ❌ |
| GET | `/pmh/development` | ❌ | ❌ | ❌ | ✅ | ❌ |
| GET | `/pmh/golive` | ❌ | ❌ | ❌ | ✅ | ❌ |
| GET | `/pmh/notifications` | ❌ | ❌ | ❌ | ✅ | ❌ |
| GET | `/pmh/outstanding-payment/export` | ❌ | ❌ | ❌ | ✅ | ❌ |
| GET | `/pmh/outstanding-payment` | ❌ | ❌ | ❌ | ✅ | ❌ |
| GET | `/pmh/persetujuan` | ❌ | ❌ | ❌ | ✅ | ❌ |
| GET | `/pmh/review/{changeRequest}` | ❌ | ❌ | ❌ | ✅ | ❌ |
| GET | `/presales/change-requests` | ❌ | ❌ | ❌ | ❌ | ✅ |
| GET | `/presales/dashboard` | ❌ | ❌ | ❌ | ❌ | ✅ |
| GET | `/presales/development` | ❌ | ❌ | ❌ | ❌ | ✅ |
| GET | `/presales/golive` | ❌ | ❌ | ❌ | ❌ | ✅ |
| GET | `/presales/notifications` | ❌ | ❌ | ❌ | ❌ | ✅ |
| GET | `/presales/persetujuan` | ❌ | ❌ | ❌ | ❌ | ✅ |
| GET | `/presales/review/{changeRequest}` | ❌ | ❌ | ❌ | ❌ | ✅ |
| GET | `/profile/view` | ✅ | ✅ | ✅ | ✅ | ✅ |
| GET | `/profile` | ✅ | ✅ | ✅ | ✅ | ✅ |
| POST | `/admin/clients` | ✅ | ❌ | ❌ | ❌ | ❌ |
| POST | `/admin/pegawai/{pegawai}/toggle-status` | ✅ | ❌ | ❌ | ❌ | ❌ |
| POST | `/admin/pegawai` | ✅ | ❌ | ❌ | ❌ | ❌ |
| POST | `/admin/projects` | ✅ | ❌ | ❌ | ❌ | ❌ |
| POST | `/change-requests/{changeRequest}/analysis` | ✅ | ❌ | ✅ | ❌ | ❌ |
| POST | `/change-requests/{changeRequest}/approve-pmh` | ❌ | ❌ | ❌ | ✅ | ❌ |
| POST | `/change-requests/{changeRequest}/quotation/client` | ✅ | ✅ | ❌ | ❌ | ❌ |
| POST | `/change-requests/{changeRequest}/quotation/save` | ✅ | ❌ | ❌ | ❌ | ✅ |
| POST | `/change-requests/{changeRequest}/quotation` | ✅ | ❌ | ❌ | ❌ | ✅ |
| POST | `/change-requests/{changeRequest}/sequential-status` | ✅ | ❌ | ✅ | ✅ | ❌ |
| POST | `/change-requests/{changeRequest}/status` | ✅ | ❌ | ✅ | ✅ | ❌ |
| POST | `/change-requests` | ✅ | ✅ | ✅ | ❌ | ❌ |
| POST | `/invoices/{invoice}/documents` | ✅ | ❌ | ❌ | ❌ | ✅ |
| POST | `/invoices/{invoice}/issue` | ✅ | ❌ | ❌ | ❌ | ✅ |
| POST | `/master/clients` | ✅ | ❌ | ❌ | ❌ | ❌ |
| POST | `/master/pegawai` | ✅ | ❌ | ❌ | ❌ | ❌ |
| POST | `/master/projects` | ✅ | ❌ | ❌ | ❌ | ❌ |
| POST | `/notifications/clear-read` | ✅ | ✅ | ✅ | ✅ | ✅ |
| POST | `/notifications/mark-all-read` | ✅ | ✅ | ✅ | ✅ | ✅ |
| POST | `/notifications/{id}/read` | ✅ | ✅ | ✅ | ✅ | ✅ |
| POST | `/pmh/outstanding-payment/{invoice}/assist` | ❌ | ❌ | ❌ | ✅ | ❌ |
| POST | `/pmh/review/{changeRequest}/decision` | ❌ | ❌ | ❌ | ✅ | ❌ |
| POST | `/profile/password` | ✅ | ✅ | ✅ | ✅ | ✅ |
| POST | `/switch-role` | ❌ | ❌ | ❌ | ❌ | ❌ |
| PUT | `/admin/clients/{client}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| PUT | `/admin/pegawai/{pegawai}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| PUT | `/admin/projects/{project}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| PUT | `/change-requests/{changeRequest}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| PUT | `/master/clients/{client}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| PUT | `/master/pegawai/{pegawai}` | ✅ | ❌ | ❌ | ❌ | ❌ |
| PUT | `/master/projects/{project}` | ✅ | ❌ | ❌ | ❌ | ❌ |
<!-- route:selesai -->
