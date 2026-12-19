-- =====================================================================
-- Contoh DDL dan DML aplikasi Monitoring CR (PostgreSQL)
--
-- Aman dijalankan utuh: setiap bagian dibungkus transaksi yang diakhiri
-- ROLLBACK, jadi tidak ada data atau tabel yang tertinggal.
-- Jalankan setelah `php artisan migrate`:
--   psql -d cr_monitoring -f docs/database/KUERI.sql
-- =====================================================================


-- =====================================================================
-- 1. DDL
-- =====================================================================
BEGIN;
CREATE SCHEMA contoh_ddl;
SET LOCAL search_path TO contoh_ddl, public;

-- Master klien (dipersingkat dari skema asli).
CREATE TABLE clients (
    id      bigserial PRIMARY KEY,
    company varchar(255) NOT NULL
);

-- One-to-many: satu klien punya banyak proyek.
CREATE TABLE projects (
    id          bigserial PRIMARY KEY,
    client_id   bigint NOT NULL REFERENCES clients (id) ON DELETE CASCADE,
    kode_proyek varchar(255) NOT NULL UNIQUE,
    nama_proyek varchar(255) NOT NULL
);

-- Transaksi: klien dan proyek tidak bisa dihapus selama masih punya CR.
CREATE TABLE change_requests (
    id                  bigserial PRIMARY KEY,
    kode_cr             varchar(255) NOT NULL UNIQUE,
    client_id           bigint NOT NULL REFERENCES clients (id) ON DELETE RESTRICT,
    project_id          bigint NOT NULL REFERENCES projects (id) ON DELETE RESTRICT,
    judul               varchar(255) NOT NULL,
    prioritas           varchar(255) NOT NULL DEFAULT 'normal' CHECK (prioritas IN ('normal', 'urgent')),
    mindesk_analisis    integer NOT NULL DEFAULT 0,
    mindesk_development integer NOT NULL DEFAULT 0,
    mindesk_testing     integer NOT NULL DEFAULT 0,
    harga_penawaran     numeric(15, 2) NOT NULL DEFAULT 0
);

-- Invoice tidak ikut hilang saat CR dihapus.
CREATE TABLE invoices (
    id                bigserial PRIMARY KEY,
    change_request_id bigint NOT NULL REFERENCES change_requests (id) ON DELETE RESTRICT,
    invoice_number    varchar(255) NOT NULL UNIQUE,
    percentage        numeric(5, 2) NOT NULL,
    nominal           numeric(15, 2) NOT NULL
);

-- Many-to-many: pasangan CR dan PM tidak boleh kembar.
CREATE TABLE change_request_pm (
    id                bigserial PRIMARY KEY,
    change_request_id bigint NOT NULL REFERENCES change_requests (id) ON DELETE CASCADE,
    pm_id             bigint NOT NULL REFERENCES public.users (id) ON DELETE CASCADE,
    UNIQUE (change_request_id, pm_id)
);

-- Migrasi 000016: angka tidak boleh negatif.
ALTER TABLE change_requests
    ADD CONSTRAINT change_requests_mandays_check
        CHECK (mindesk_analisis >= 0 AND mindesk_development >= 0 AND mindesk_testing >= 0);
ALTER TABLE invoices
    ADD CONSTRAINT invoices_nominal_check CHECK (nominal >= 0),
    ADD CONSTRAINT invoices_percentage_check CHECK (percentage BETWEEN 0 AND 100);

-- Migrasi 000017: index foreign key dan index pencarian teks.
CREATE INDEX invoices_change_request_id_index ON invoices (change_request_id);
CREATE INDEX change_requests_judul_trgm_index ON change_requests USING gin (judul gin_trgm_ops);
ROLLBACK;


-- =====================================================================
-- 2. DML: alur satu CR dari pengajuan sampai penagihan
--    Di aplikasi, setiap langkah adalah satu transaksi tersendiri.
-- =====================================================================
BEGIN;

-- Data master untuk contoh.
INSERT INTO users (name, email, password, role)
VALUES ('PIC Contoh', 'pic@contoh.test', '-', 'client'),
       ('PM Contoh', 'pm@contoh.test', '-', 'pm'),
       ('PM Head Contoh', 'pmh@contoh.test', '-', 'pmh');

WITH klien AS (
    INSERT INTO clients (company, nickname) VALUES ('PT Contoh', 'CTH') RETURNING id
)
INSERT INTO projects (client_id, pm_id, kode_proyek, nama_proyek)
SELECT klien.id, users.id, 'PRJ-CONTOH', 'Proyek Contoh'
FROM klien, users WHERE users.email = 'pm@contoh.test';

-- CREATE: pengajuan CR. client_id dan pm_id diambil dari proyeknya.
INSERT INTO change_requests (kode_cr, user_id, client_id, project_id, pm_id, judul, deskripsi, tanggal_pengajuan, status, created_at, updated_at)
SELECT 'CR-CONTOH-1', (SELECT id FROM users WHERE email = 'pic@contoh.test'), p.client_id, p.id, p.pm_id,
       'Tambah laporan bulanan', 'Contoh', CURRENT_DATE, 'diajukan', now(), now()
FROM projects p WHERE p.kode_proyek = 'PRJ-CONTOH';

-- Penugasan PM; pasangan yang sudah ada dilewati.
INSERT INTO change_request_pm (change_request_id, pm_id)
SELECT id, pm_id FROM change_requests WHERE kode_cr = 'CR-CONTOH-1'
ON CONFLICT (change_request_id, pm_id) DO NOTHING;

-- Kunci baris CR agar dua keputusan yang bersamaan diproses bergantian.
SELECT id, status FROM change_requests WHERE kode_cr = 'CR-CONTOH-1' FOR UPDATE;

-- Verifikasi PM: mandays diisi, status naik, riwayat dicatat bersama.
UPDATE change_requests
SET mindesk_analisis = 2, mindesk_development = 10, mindesk_testing = 3, status = 'awaiting_pmh', updated_at = now()
WHERE kode_cr = 'CR-CONTOH-1';

INSERT INTO change_request_status_histories (change_request_id, kode_cr, from_status, to_status, user_name, created_at)
SELECT id, kode_cr, 'diajukan', status, 'PM Contoh', now() FROM change_requests WHERE kode_cr = 'CR-CONTOH-1';

-- Approval PM Head: hanya berlaku bila status masih menunggu keputusan.
UPDATE change_requests
SET status = 'validated', pmh_approved_at = now(),
    pmh_approved_by = (SELECT id FROM users WHERE email = 'pmh@contoh.test'), updated_at = now()
WHERE kode_cr = 'CR-CONTOH-1' AND status IN ('awaiting_pmh', 'review_pmh');

-- Quotation: harga = total mandays x Rp1.500.000, lalu CR masuk development.
UPDATE change_requests
SET harga_penawaran = (mindesk_analisis + mindesk_development + mindesk_testing) * 1500000, status = 'development', updated_at = now()
WHERE kode_cr = 'CR-CONTOH-1';

-- Penagihan: dua termin dengan nominal dihitung dari persentase.
INSERT INTO invoices (change_request_id, invoice_number, term_name, percentage, nominal, planned_payment_date, payment_status)
SELECT cr.id, 'INV-CONTOH-' || t.urutan, 'Termin ' || t.urutan, t.persen, cr.harga_penawaran * t.persen / 100,
       CURRENT_DATE + t.urutan * 30, 'pending'
FROM change_requests cr
CROSS JOIN (VALUES (1, 40), (2, 60)) AS t (urutan, persen)
WHERE cr.kode_cr = 'CR-CONTOH-1';

-- Pembayaran termin pertama.
UPDATE invoices SET payment_status = 'paid', actual_payment_date = CURRENT_DATE
WHERE invoice_number = 'INV-CONTOH-1'
RETURNING invoice_number, nominal, payment_status;

-- DELETE yang ditolak: CR sudah punya invoice. SAVEPOINT menjaga transaksi tetap hidup.
SAVEPOINT sebelum_hapus;
DO $$
BEGIN
    DELETE FROM change_requests WHERE kode_cr = 'CR-CONTOH-1';
    RAISE EXCEPTION 'Seharusnya ditolak';
EXCEPTION
    WHEN foreign_key_violation OR restrict_violation THEN
        RAISE NOTICE 'CR tidak bisa dihapus karena sudah punya invoice.';
END $$;
RELEASE SAVEPOINT sebelum_hapus;


-- =====================================================================
-- 3. SELECT (membaca data contoh di atas beserta data yang sudah ada)
-- =====================================================================

-- JOIN, filter, pencarian, pengurutan, paginasi: daftar CR halaman pertama.
-- ILIKE tidak membedakan huruf besar dan kecil.
SELECT cr.kode_cr, cr.judul, k.company, p.nama_proyek, cr.status
FROM change_requests cr
JOIN clients k ON k.id = cr.client_id
JOIN projects p ON p.id = cr.project_id
WHERE cr.status <> 'draft' AND (cr.judul ILIKE '%LAPORAN%' OR cr.kode_cr ILIKE '%LAPORAN%')
ORDER BY cr.created_at DESC, cr.id DESC
LIMIT 10 OFFSET 0;

-- LEFT JOIN: semua proyek, termasuk yang belum punya PM di tabel pivot.
SELECT p.kode_proyek, string_agg(u.name, ', ' ORDER BY u.name) AS daftar_pm
FROM projects p
LEFT JOIN project_pm pp ON pp.project_id = p.id
LEFT JOIN users u ON u.id = pp.pm_id
GROUP BY p.id, p.kode_proyek
ORDER BY p.kode_proyek
LIMIT 10;

-- GROUP BY: jumlah CR per status untuk kartu dashboard.
SELECT LOWER(status) AS status, COUNT(*) AS total
FROM change_requests
WHERE status <> 'draft'
GROUP BY LOWER(status)
ORDER BY total DESC;

-- Agregasi bersyarat: empat kartu outstanding payment dalam satu kali baca.
SELECT COALESCE(SUM(nominal) FILTER (WHERE payment_status = 'pending'), 0) AS total_tagihan,
       COUNT(*) FILTER (WHERE payment_status = 'pending' AND planned_payment_date BETWEEN CURRENT_DATE AND date_trunc('week', CURRENT_DATE)::date + 6) AS jatuh_tempo_minggu_ini,
       COUNT(*) FILTER (WHERE payment_status = 'pending' AND planned_payment_date < CURRENT_DATE) AS lewat_jatuh_tempo,
       COUNT(*) FILTER (WHERE payment_status = 'paid' AND date_trunc('month', actual_payment_date) = date_trunc('month', CURRENT_DATE)) AS terbayar_bulan_ini
FROM invoices
WHERE payment_status <> 'cancelled';

-- HAVING: klien dengan tagihan belum dibayar di atas Rp10 juta.
SELECT k.company, SUM(i.nominal) AS belum_dibayar
FROM invoices i
JOIN change_requests cr ON cr.id = i.change_request_id
JOIN clients k ON k.id = cr.client_id
WHERE i.payment_status = 'pending'
GROUP BY k.id, k.company
HAVING SUM(i.nominal) > 10000000
ORDER BY belum_dibayar DESC;

-- Subquery: CR yang harganya di atas rata-rata.
SELECT kode_cr, harga_penawaran
FROM change_requests
WHERE harga_penawaran > (SELECT AVG(harga_penawaran) FROM change_requests WHERE harga_penawaran > 0)
ORDER BY harga_penawaran DESC
LIMIT 10;

-- CTE: tren CR masuk enam bulan terakhir, bulan kosong tetap tampil dengan nilai 0.
WITH bulan AS (
    SELECT generate_series(date_trunc('month', CURRENT_DATE) - INTERVAL '5 months', date_trunc('month', CURRENT_DATE), INTERVAL '1 month')::date AS awal
), masuk AS (
    SELECT date_trunc('month', tanggal_pengajuan)::date AS awal, COUNT(*) AS total
    FROM change_requests
    WHERE status <> 'draft'
    GROUP BY 1
)
SELECT to_char(bulan.awal, 'YYYY-MM') AS bulan, COALESCE(masuk.total, 0) AS cr_masuk
FROM bulan
LEFT JOIN masuk USING (awal)
ORDER BY bulan.awal;

-- CTE dan window function: lama CR berada di setiap status, dari tabel riwayat.
WITH langkah AS (
    SELECT kode_cr, to_status, created_at,
           LEAD(created_at) OVER (PARTITION BY kode_cr ORDER BY created_at, id) AS berikutnya
    FROM change_request_status_histories
)
SELECT to_status, COUNT(*) AS jumlah, AVG(berikutnya - created_at) AS rata_rata_durasi
FROM langkah
WHERE berikutnya IS NOT NULL
GROUP BY to_status
ORDER BY rata_rata_durasi DESC;

-- Batalkan semua data contoh. Di aplikasi, langkah yang berhasil diakhiri COMMIT.
ROLLBACK;
