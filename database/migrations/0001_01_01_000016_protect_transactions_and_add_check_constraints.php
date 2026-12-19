<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - CR dan invoice tidak lagi ikut terhapus (cascade) saat klien, proyek, pembuat, atau CR induknya dihapus.
 * - Mandays, harga, nominal, dan persentase tidak boleh negatif (CHECK, khusus PostgreSQL).
 */
return new class extends Migration
{
    /** [tabel, kolom, tabel rujukan] yang diubah dari CASCADE menjadi RESTRICT. */
    private const PROTECTED_KEYS = [
        ['change_requests', 'user_id', 'users'],
        ['change_requests', 'client_id', 'clients'],
        ['change_requests', 'project_id', 'projects'],
        ['invoices', 'change_request_id', 'change_requests'],
    ];

    /** [tabel, nama constraint, kondisi] */
    private const CHECKS = [
        ['change_requests', 'change_requests_mandays_check', 'mindesk_analisis >= 0 AND mindesk_development >= 0 AND mindesk_testing >= 0'],
        ['change_requests', 'change_requests_harga_check', 'harga_penawaran >= 0 AND biaya_pengerjaan >= 0'],
        ['invoices', 'invoices_nominal_check', 'nominal >= 0'],
        ['invoices', 'invoices_percentage_check', 'percentage BETWEEN 0 AND 100'],
    ];

    public function up(): void
    {
        $this->assertExistingDataIsValid();
        $this->replaceForeignKeys('restrict');

        // SQLite tidak mendukung ALTER TABLE ... ADD CONSTRAINT.
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::CHECKS as [$table, $name, $condition]) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::CHECKS as [$table, $name]) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
            }
        }

        $this->replaceForeignKeys('cascade');
    }

    /** Data lama yang melanggar dilaporkan, bukan diubah diam-diam. */
    private function assertExistingDataIsValid(): void
    {
        $problems = [];
        foreach (self::CHECKS as [$table, $name, $condition]) {
            $ids = DB::table($table)->whereRaw("NOT ({$condition})")->orderBy('id')->limit(20)->pluck('id');
            if ($ids->isNotEmpty()) {
                $problems[] = "{$table} id " . $ids->implode(', ') . " melanggar: {$condition}";
            }
        }

        if ($problems) {
            throw new RuntimeException("Perbaiki data berikut sebelum migrasi dijalankan ulang:\n- " . implode("\n- ", $problems));
        }
    }

    private function replaceForeignKeys(string $onDelete): void
    {
        foreach (self::PROTECTED_KEYS as [$table, $column, $references]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $references, $onDelete) {
                $blueprint->dropForeign([$column]);
                $blueprint->foreign($column)->references('id')->on($references)->onDelete($onDelete);
            });
        }
    }
};
