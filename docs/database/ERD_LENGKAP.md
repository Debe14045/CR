# ERD Lengkap — Monitoring CR

Mengikuti skema hasil migrasi `0001_01_01_000000` sampai `0001_01_01_000020` (sudah termasuk `dokumen_link`, `projects.status`, dan kolom bantuan penagihan di `invoices`, yang belum ada di [ERD.md](ERD.md)).

## 1. Diagram aplikasi

```mermaid
erDiagram
    users ||--o{ change_requests : "user_id (pembuat)"
    users |o--o{ change_requests : "pm_id (PM utama)"
    users |o--o{ change_requests : "pmh_approved_by"
    users |o--o{ projects : "pm_id (PM utama)"
    users ||--o{ project_pm : "pm_id"
    users ||--o{ change_request_pm : "pm_id"
    users |o--o{ client_pics : "user_id (akun PIC)"
    users |o--o{ pegawais : "user_id"
    users ||--o{ notifications : "user_id"
    users |o--o{ change_request_status_histories : "user_id (pelaku)"
    users |o--o{ invoices : "assisted_by (PM Head)"

    clients ||--o{ client_pics : "client_id"
    clients ||--o{ projects : "client_id"
    clients ||--o{ change_requests : "client_id"

    projects ||--o{ change_requests : "project_id"
    projects ||--o{ project_pm : "project_id"

    change_requests ||--o{ change_request_pm : "change_request_id"
    change_requests ||--o{ invoices : "change_request_id"
    change_requests |o--o{ notifications : "change_request_id"
    change_requests |o--o{ change_request_status_histories : "change_request_id"

    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at
        varchar password
        varchar role "admin|client|pm|pmh|presales"
        varchar phone
        boolean can_act_as_pm "PMH merangkap PM"
        varchar password_otp
        timestamp otp_expires_at
        varchar remember_token
        timestamp created_at
        timestamp updated_at
    }
    pegawais {
        bigint id PK
        bigint user_id FK "nullable, set null"
        varchar nip UK
        varchar name
        varchar email
        varchar phone
        varchar divisi
        varchar departemen
        varchar position "nullable"
        varchar role "pm|pmh|presales|admin|staff"
        text address
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }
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
        bigint client_id FK "cascade"
        bigint user_id FK "nullable, set null"
        enum role_type "marketing|procurement|it"
        varchar name
        varchar email
        varchar phone
        timestamp created_at
        timestamp updated_at
    }
    projects {
        bigint id PK
        bigint client_id FK "cascade"
        bigint pm_id FK "nullable, set null"
        varchar kode_proyek UK
        varchar nama_proyek
        text deskripsi
        varchar status "aktif|selesai (CHECK)"
        timestamp created_at
        timestamp updated_at
    }
    project_pm {
        bigint id PK
        bigint project_id FK "cascade"
        bigint pm_id FK "cascade"
        timestamp created_at
        timestamp updated_at
    }
    change_requests {
        bigint id PK
        varchar kode_cr UK
        bigint user_id FK "restrict"
        bigint client_id FK "restrict"
        bigint project_id FK "restrict"
        bigint pm_id FK "nullable, set null"
        varchar cr_owner
        varchar judul
        enum prioritas "normal|urgent"
        text deskripsi
        text alasan
        text catatan_pengajuan
        date tanggal_pengajuan
        date target_selesai
        varchar dokumen_cr
        varchar dokumen_link
        varchar dokumen_lainnya
        boolean solution_paper_required
        varchar solution_paper_file
        int mindesk_analisis
        int mindesk_development
        int mindesk_testing
        text catatan_analisis
        decimal harga_penawaran
        decimal biaya_pengerjaan
        varchar quotation_file
        date quotation_date
        date quotation_valid_until
        varchar quotation_delivery_method
        varchar quotation_delivery_target
        timestamp pmh_approved_at
        bigint pmh_approved_by FK "nullable, set null"
        text catatan_approval
        text catatan_revisi
        text reject_reason
        varchar status "draft|diajukan|analisa|development|sit|uat|golive|invoicing|..."
        varchar berita_acara_file
        varchar berita_acara_no
        date berita_acara_date
        timestamp created_at
        timestamp updated_at
    }
    change_request_pm {
        bigint id PK
        bigint change_request_id FK "cascade"
        bigint pm_id FK "cascade"
        timestamp created_at
        timestamp updated_at
    }
    change_request_status_histories {
        bigint id PK
        bigint change_request_id FK "nullable, set null"
        varchar kode_cr "salinan, indexed"
        varchar from_status
        varchar to_status
        bigint user_id FK "nullable, set null"
        varchar user_name "salinan"
        varchar user_role "salinan"
        text note
        varchar ip_address
        timestamp created_at
    }
    invoices {
        bigint id PK
        bigint change_request_id FK "restrict"
        varchar invoice_number UK
        varchar term_name
        decimal percentage "CHECK 0-100"
        decimal nominal "CHECK >= 0"
        text job_description
        date invoice_date
        date planned_payment_date
        date actual_payment_date
        enum payment_status "pending|paid|cancelled"
        varchar gr_file
        varchar gr_number
        varchar journal_file
        varchar journal_number
        varchar ba_file
        text catatan_penagihan
        bigint assisted_by FK "nullable, set null"
        timestamp assisted_at
        timestamp created_at
        timestamp updated_at
    }
    notifications {
        bigint id PK
        bigint user_id FK "cascade"
        bigint change_request_id FK "nullable, cascade"
        varchar target_role
        varchar title
        text message
        varchar type "success|warning|danger|info"
        varchar category
        varchar action_url
        boolean is_read
        timestamp created_at
        timestamp updated_at
    }
```

## 2. Tabel infrastruktur Laravel (di luar domain)

```mermaid
erDiagram
    users ||--o{ sessions : "user_id (nullable, tanpa FK)"
    users ||--o| password_reset_tokens : "email (logis)"

    sessions {
        varchar id PK
        bigint user_id "indexed"
        varchar ip_address
        text user_agent
        longtext payload
        int last_activity
    }
    password_reset_tokens {
        varchar email PK
        varchar token
        timestamp created_at
    }
    cache { varchar key PK
        mediumtext value
        int expiration }
    cache_locks { varchar key PK
        varchar owner
        int expiration }
    jobs { bigint id PK
        varchar queue
        longtext payload
        tinyint attempts
        int reserved_at
        int available_at
        int created_at }
    job_batches { varchar id PK
        varchar name
        int total_jobs
        int pending_jobs
        int failed_jobs
        longtext failed_job_ids
        int created_at
        int finished_at }
    failed_jobs { bigint id PK
        varchar uuid UK
        text connection
        text queue
        longtext payload
        longtext exception
        timestamp failed_at }
```

## 3. Ringkasan relasi

| Induk | Anak | Kolom FK | Kardinalitas | ON DELETE |
|---|---|---|---|---|
| clients | client_pics | client_id | 1 : N | CASCADE |
| clients | projects | client_id | 1 : N | CASCADE |
| clients | change_requests | client_id | 1 : N | RESTRICT |
| projects | change_requests | project_id | 1 : N | RESTRICT |
| users | change_requests | user_id (pembuat) | 1 : N | RESTRICT |
| users | change_requests | pm_id | 1 : N (opsional) | SET NULL |
| users | change_requests | pmh_approved_by | 1 : N (opsional) | SET NULL |
| users | projects | pm_id | 1 : N (opsional) | SET NULL |
| users | client_pics | user_id | 1 : N (opsional) | SET NULL |
| users | pegawais | user_id | 1 : N (opsional) | SET NULL |
| users | notifications | user_id | 1 : N | CASCADE |
| users | change_request_status_histories | user_id | 1 : N (opsional) | SET NULL |
| users | invoices | assisted_by | 1 : N (opsional) | SET NULL |
| projects ↔ users | project_pm | project_id, pm_id | M : N | CASCADE |
| change_requests ↔ users | change_request_pm | change_request_id, pm_id | M : N | CASCADE |
| change_requests | invoices | change_request_id | 1 : N | RESTRICT |
| change_requests | notifications | change_request_id | 1 : N (opsional) | CASCADE |
| change_requests | change_request_status_histories | change_request_id | 1 : N (opsional) | SET NULL |

## 4. Constraint & aturan penting

- **Unik**: `users.email`, `projects.kode_proyek`, `change_requests.kode_cr`, `invoices.invoice_number`, `pegawais.nip`, `(project_id, pm_id)` di `project_pm`, `(change_request_id, pm_id)` di `change_request_pm`.
- **CHECK (PostgreSQL)**: mandays dan harga/biaya ≥ 0, `invoices.nominal` ≥ 0, `invoices.percentage` 0–100, `projects.status` ∈ {aktif, selesai}.
- **Append-only**: `change_request_status_histories` dilindungi trigger (UPDATE/DELETE/TRUNCATE ditolak, kecuali SET NULL dari FK).
- **Index** (PostgreSQL + pg_trgm GIN pada `judul`, `kode_cr`, `deskripsi`): lihat migrasi `...000017`.
