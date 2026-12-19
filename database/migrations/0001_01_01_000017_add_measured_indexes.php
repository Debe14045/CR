<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Hanya index yang terbukti dipakai dan mempercepat kueri; angkanya di docs/database/OPTIMASI.md. */
return new class extends Migration
{
    /** [tabel, kolom] untuk index B-tree biasa (PostgreSQL tidak membuat index foreign key otomatis). */
    private const INDEXES = [
        ['change_requests', ['created_at', 'id']],
        ['change_requests', ['client_id', 'created_at']],
        ['change_requests', ['project_id']],
        ['change_requests', ['status']],
        ['change_requests', ['tanggal_pengajuan']],
        ['invoices', ['change_request_id']],
        ['change_request_status_histories', ['change_request_id']],
        ['notifications', ['user_id', 'created_at']],
        ['notifications', ['target_role', 'created_at']],
    ];

    /** Kolom pencarian teks `ILIKE '%kata%'`, yang tidak bisa dilayani index B-tree. */
    private const TRIGRAM_COLUMNS = ['judul', 'kode_cr', 'deskripsi'];

    public function up(): void
    {
        foreach (self::INDEXES as [$table, $columns]) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns));
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            foreach (self::TRIGRAM_COLUMNS as $column) {
                DB::statement("CREATE INDEX change_requests_{$column}_trgm_index ON change_requests USING gin ({$column} gin_trgm_ops)");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::TRIGRAM_COLUMNS as $column) {
                DB::statement("DROP INDEX IF EXISTS change_requests_{$column}_trgm_index");
            }
        }

        foreach (self::INDEXES as [$table, $columns]) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($columns));
        }
    }
};
