# ERD

Diagram ini mengikuti skema hasil migrasi `0001_01_01_000000` sampai `0001_01_01_000017`. Tabel bawaan Laravel (sesi, cache, antrean) tidak digambar. Arti tiap kolom ada di [KAMUS_DATA.md](KAMUS_DATA.md).

```mermaid
erDiagram
    change_requests ||--o{ change_request_pm : change_request_id
    change_requests |o--o{ change_request_status_histories : change_request_id
    change_requests ||--o{ invoices : change_request_id
    change_requests |o--o{ notifications : change_request_id
    clients ||--o{ change_requests : client_id
    clients ||--o{ client_pics : client_id
    clients ||--o{ projects : client_id
    projects ||--o{ change_requests : project_id
    projects ||--o{ project_pm : project_id
    users ||--o{ change_request_pm : pm_id
    users |o--o{ change_request_status_histories : user_id
    users |o--o{ change_requests : pm_id
    users |o--o{ change_requests : pmh_approved_by
    users ||--o{ change_requests : user_id
    users |o--o{ client_pics : user_id
    users ||--o{ notifications : user_id
    users |o--o{ pegawais : user_id
    users ||--o{ project_pm : pm_id
    users |o--o{ projects : pm_id

    clients {
        bigint id PK
        varchar company
        varchar nickname
        text address
        timestamp created_at
        timestamp updated_at
    }
    client_pics {
        bigint id PK
        bigint client_id FK
        bigint user_id FK
        varchar role_type
        varchar name
        varchar email
        varchar phone
        timestamp created_at
        timestamp updated_at
    }
    projects {
        bigint id PK
        bigint client_id FK
        varchar kode_proyek UK
        varchar nama_proyek
        text deskripsi
        timestamp created_at
        timestamp updated_at
        bigint pm_id FK
    }
    pegawais {
        bigint id PK
        bigint user_id FK
        varchar nip UK
        varchar name
        varchar email
        varchar phone
        varchar position
        varchar role
        text address
        boolean is_active
        timestamp created_at
        timestamp updated_at
        varchar divisi
        varchar departemen
    }
    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at
        varchar password
        varchar role
        varchar phone
        boolean can_act_as_pm
        varchar password_otp
        timestamp otp_expires_at
        varchar remember_token
        timestamp created_at
        timestamp updated_at
    }
    project_pm {
        bigint id PK
        bigint project_id FK
        bigint pm_id FK
        timestamp created_at
        timestamp updated_at
    }
    change_request_pm {
        bigint id PK
        bigint change_request_id FK
        bigint pm_id FK
        timestamp created_at
        timestamp updated_at
    }
    change_requests {
        bigint id PK
        varchar kode_cr UK
        bigint user_id FK
        bigint client_id FK
        bigint project_id FK
        varchar judul
        varchar prioritas
        text deskripsi
        text alasan
        text catatan_pengajuan
        date tanggal_pengajuan
        date target_selesai
        varchar dokumen_cr
        varchar dokumen_lainnya
        boolean solution_paper_required
        varchar solution_paper_file
        integer mindesk_analisis
        integer mindesk_development
        integer mindesk_testing
        text catatan_analisis
        numeric harga_penawaran
        numeric biaya_pengerjaan
        varchar quotation_file
        timestamp pmh_approved_at
        bigint pmh_approved_by FK
        text catatan_approval
        text catatan_revisi
        text reject_reason
        varchar status
        varchar berita_acara_file
        varchar berita_acara_no
        date berita_acara_date
        timestamp created_at
        timestamp updated_at
        bigint pm_id FK
        varchar cr_owner
        date quotation_date
        date quotation_valid_until
        varchar quotation_delivery_method
        varchar quotation_delivery_target
    }
    invoices {
        bigint id PK
        bigint change_request_id FK
        varchar invoice_number UK
        varchar term_name
        numeric percentage
        numeric nominal
        text job_description
        date invoice_date
        date planned_payment_date
        date actual_payment_date
        varchar payment_status
        varchar gr_file
        varchar gr_number
        varchar journal_file
        varchar journal_number
        varchar ba_file
        timestamp created_at
        timestamp updated_at
    }
    change_request_status_histories {
        bigint id PK
        bigint change_request_id FK
        varchar kode_cr
        varchar from_status
        varchar to_status
        bigint user_id FK
        varchar user_name
        varchar user_role
        text note
        varchar ip_address
        timestamp created_at
    }
    notifications {
        bigint id PK
        bigint user_id FK
        varchar target_role
        bigint change_request_id FK
        varchar title
        text message
        varchar type
        varchar category
        varchar action_url
        boolean is_read
        timestamp created_at
        timestamp updated_at
    }
```

Label pada garis adalah kolom foreign key. `||` berarti wajib punya induk, `|o` berarti boleh kosong, dan `o{` berarti nol atau banyak baris.

## Pengelompokan tabel

| Kelompok | Tabel |
|---|---|
| Master | `clients`, `client_pics`, `projects`, `pegawais`, `users` |
| Transaksi | `change_requests`, `invoices`, `change_request_status_histories`, `notifications` |
| Relasi many-to-many | `project_pm`, `change_request_pm` |

## Aturan hapus

| Yang dihapus | Akibat |
|---|---|
| Klien, proyek, atau pembuat yang punya CR | Ditolak (RESTRICT) |
| CR yang punya invoice | Ditolak (RESTRICT) |
| CR tanpa invoice | Riwayat tetap ada, `change_request_id` menjadi NULL dan `kode_cr` tersimpan |
| Klien tanpa CR | Kontak dan proyeknya ikut terhapus (CASCADE) |
| Akun PM | Penugasan di tabel pivot terhapus, `pm_id` menjadi NULL |

Aplikasi masih bisa menghapus klien yang punya CR selama belum ada invoice. CR dihapus lebih dulu lewat model sehingga tercatat di riwayat.

## Redundansi yang ditemukan

Struktur kolom di bawah ini **belum diubah**. Usulan perlu disetujui dulu karena memengaruhi banyak halaman.

| No | Temuan | Jenis | Usulan |
|---|---|---|---|
| 1 | `change_requests.client_id` sudah bisa diketahui dari `project_id` | Ketergantungan transitif (melanggar 3NF) | Pertahankan karena mempercepat filter per klien, tetapi jaga dengan foreign key gabungan `(project_id, client_id)` ke `projects (id, client_id)` dengan ON UPDATE CASCADE |
| 2 | `projects.pm_id` mengulang satu baris `project_pm`; `change_requests.pm_id` mengulang `change_request_pm` | Data ganda | Tambah kolom `is_primary` di pivot, lalu hapus `pm_id` |
| 3 | `change_request_pm` selalu disalin dari `project_pm` | Data ganda | Hapus bila PM CR selalu sama dengan PM proyek; pertahankan bila kelak boleh berbeda |
| 4 | Nama, email, dan telepon ada di `users`, `client_pics`, dan `pegawais` | Data ganda | Jadikan `users` sumber utama; kolom di dua tabel lain hanya untuk orang tanpa akun |
| 5 | `pegawais.role` mengulang `users.role` | Data ganda | Hapus `pegawais.role` dan ambil dari `users` |
| 6 | `users.password_otp` dan `users.otp_expires_at` hanya dipakai `PasswordController`, yang tidak punya rute | Kolom mati | Hapus lewat migrasi |
| 7 | `kode_cr`, `user_name`, dan `user_role` di tabel riwayat | Salinan yang disengaja | Pertahankan, karena riwayat harus tetap terbaca setelah CR atau akun dihapus |

Risiko nomor 1 sudah dicegah di aplikasi: klien sebuah proyek tidak bisa diganti setelah proyek itu punya CR. Tanpa aturan ini, `client_id` pada CR lama tidak ikut berubah dan CR tetap tampil di klien lama. Database sendiri belum menjaganya sampai foreign key gabungan di atas dibuat.
