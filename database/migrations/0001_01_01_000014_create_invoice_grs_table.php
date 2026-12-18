<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('invoice_grs')) {
            Schema::create('invoice_grs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->string('gr_number', 100)->nullable();
                $table->string('gr_file')->nullable();
                $table->timestamps();
            });
        }

        // Backfill data GR yang sebelumnya tersimpan langsung di tabel invoices
        $now = now();
        $existingInvoices = DB::table('invoices')
            ->where(function ($q) {
                $q->whereNotNull('gr_number')->where('gr_number', '!=', '')
                  ->orWhere(function ($sub) {
                      $sub->whereNotNull('gr_file')->where('gr_file', '!=', '');
                  });
            })
            ->get(['id', 'gr_number', 'gr_file']);

        foreach ($existingInvoices as $inv) {
            $alreadyExists = DB::table('invoice_grs')->where('invoice_id', $inv->id)->exists();
            if (!$alreadyExists) {
                DB::table('invoice_grs')->insert([
                    'invoice_id' => $inv->id,
                    'gr_number' => $inv->gr_number,
                    'gr_file' => $inv->gr_file,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_grs');
    }
};
