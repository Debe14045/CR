<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('change_request_grs') || !Schema::hasColumn('change_request_grs', 'gr_number')) {
            return;
        }

        // Bersihkan duplikat lama bila ada sebelum memasang UNIQUE index
        $duplicates = DB::table('change_request_grs')
            ->select('gr_number', DB::raw('COUNT(*) as total'))
            ->whereNotNull('gr_number')
            ->groupBy('gr_number')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('gr_number');

        foreach ($duplicates as $dupNumber) {
            $rows = DB::table('change_request_grs')
                ->where('gr_number', $dupNumber)
                ->orderBy('id')
                ->get();

            // Biarkan baris tertua tetap memakai nomor aslinya, beri nomor unik untuk baris duplikat berikutnya
            $seq = 2;
            foreach ($rows->skip(1) as $row) {
                $candidate = null;
                if (preg_match('/^(.*-)(\d+)$/', (string) $dupNumber, $m)) {
                    $prefix = $m[1];
                    $width = strlen($m[2]);
                    $try = (int) $m[2] + 1;
                    while (DB::table('change_request_grs')->where('gr_number', $prefix . str_pad((string) $try, $width, '0', STR_PAD_LEFT))->exists()) {
                        $try++;
                    }
                    $candidate = $prefix . str_pad((string) $try, $width, '0', STR_PAD_LEFT);
                } else {
                    while (DB::table('change_request_grs')->where('gr_number', $dupNumber . '-' . $seq)->exists()) {
                        $seq++;
                    }
                    $candidate = $dupNumber . '-' . $seq;
                    $seq++;
                }

                DB::table('change_request_grs')
                    ->where('id', $row->id)
                    ->update(['gr_number' => $candidate]);

                // Sinkronkan ringkasan legacy invoices.gr_number yang terhubung melalui pivot
                if (Schema::hasTable('change_request_gr_invoice') && Schema::hasTable('invoices')) {
                    $linkedInvoiceIds = DB::table('change_request_gr_invoice')
                        ->where('change_request_gr_id', $row->id)
                        ->pluck('invoice_id')
                        ->all();
                    if (!empty($linkedInvoiceIds)) {
                        DB::table('invoices')
                            ->whereIn('id', $linkedInvoiceIds)
                            ->where('gr_number', $dupNumber)
                            ->update(['gr_number' => $candidate]);
                    }
                }
            }
        }

        Schema::table('change_request_grs', function (Blueprint $table) {
            $table->unique('gr_number', 'change_request_grs_gr_number_unique');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('change_request_grs')) {
            return;
        }

        Schema::table('change_request_grs', function (Blueprint $table) {
            $table->dropUnique('change_request_grs_gr_number_unique');
        });
    }
};
