<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('change_request_grs')) {
            Schema::create('change_request_grs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('change_request_id')->constrained('change_requests')->cascadeOnDelete();
                $table->string('gr_number', 100)->nullable();
                $table->string('gr_file')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('change_request_gr_invoice')) {
            Schema::create('change_request_gr_invoice', function (Blueprint $table) {
                $table->id();
                $table->foreignId('change_request_gr_id')->constrained('change_request_grs')->cascadeOnDelete();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['change_request_gr_id', 'invoice_id'], 'cr_gr_invoice_unique');
            });
        }

        // Backfill data GR dari tabel invoice_grs (jika ada) dan kolom legacy invoices
        $now = now();
        $hasExistingCrGrs = DB::table('change_request_grs')->exists();
        if (!$hasExistingCrGrs) {
            if (Schema::hasTable('invoice_grs')) {
                $legacyGrs = DB::table('invoice_grs')
                    ->join('invoices', 'invoices.id', '=', 'invoice_grs.invoice_id')
                    ->select([
                        'invoice_grs.invoice_id',
                        'invoices.change_request_id',
                        'invoice_grs.gr_number',
                        'invoice_grs.gr_file',
                    ])
                    ->orderBy('invoice_grs.id')
                    ->get();

                foreach ($legacyGrs as $row) {
                    if (empty($row->gr_number) && empty($row->gr_file)) {
                        continue;
                    }
                    $newGrId = DB::table('change_request_grs')->insertGetId([
                        'change_request_id' => $row->change_request_id,
                        'gr_number' => $row->gr_number,
                        'gr_file' => $row->gr_file,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    DB::table('change_request_gr_invoice')->insert([
                        'change_request_gr_id' => $newGrId,
                        'invoice_id' => $row->invoice_id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            // Cek jika ada invoices legacy yang belum memiliki baris di change_request_gr_invoice
            $invoicesWithGr = DB::table('invoices')
                ->where(function ($q) {
                    $q->whereNotNull('gr_number')->where('gr_number', '!=', '')
                      ->orWhere(function ($sub) {
                          $sub->whereNotNull('gr_file')->where('gr_file', '!=', '');
                      });
                })
                ->get(['id', 'change_request_id', 'gr_number', 'gr_file']);

            foreach ($invoicesWithGr as $inv) {
                $alreadyLinked = DB::table('change_request_gr_invoice')->where('invoice_id', $inv->id)->exists();
                if ($alreadyLinked) {
                    continue;
                }
                $newGrId = DB::table('change_request_grs')->insertGetId([
                    'change_request_id' => $inv->change_request_id,
                    'gr_number' => $inv->gr_number,
                    'gr_file' => $inv->gr_file,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('change_request_gr_invoice')->insert([
                    'change_request_gr_id' => $newGrId,
                    'invoice_id' => $inv->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('change_request_gr_invoice');
        Schema::dropIfExists('change_request_grs');
    }
};
