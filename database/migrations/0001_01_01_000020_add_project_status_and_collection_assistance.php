<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - projects.status: proyek yang selesai tidak menerima CR baru. Proyek lama dianggap aktif.
 * - invoices: catatan bantuan penagihan beserta PM Head yang mendampingi dan waktunya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('status', 20)->default('aktif');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->text('catatan_penagihan')->nullable();
            $table->foreignId('assisted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assisted_at')->nullable();
        });

        // SQLite tidak mendukung ALTER TABLE ... ADD CONSTRAINT.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_status_check CHECK (status IN ('aktif', 'selesai'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE projects DROP CONSTRAINT IF EXISTS projects_status_check');
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assisted_by');
            $table->dropColumn(['catatan_penagihan', 'assisted_at']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
