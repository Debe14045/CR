<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - cr_owner: nama CR Owner yang diinput pada form pengajuan CR (BUG-005).
     * - quotation_*: metadata jadwal & tujuan pengiriman quotation Presales (BUG-007).
     */
    private array $columns = [
        'cr_owner',
        'quotation_date',
        'quotation_valid_until',
        'quotation_delivery_method',
        'quotation_delivery_target',
    ];

    public function up(): void
    {
        Schema::table('change_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('change_requests', 'cr_owner')) {
                $table->string('cr_owner', 50)->nullable();
            }
            if (!Schema::hasColumn('change_requests', 'quotation_date')) {
                $table->date('quotation_date')->nullable();
            }
            if (!Schema::hasColumn('change_requests', 'quotation_valid_until')) {
                $table->date('quotation_valid_until')->nullable();
            }
            if (!Schema::hasColumn('change_requests', 'quotation_delivery_method')) {
                $table->string('quotation_delivery_method', 20)->nullable();
            }
            if (!Schema::hasColumn('change_requests', 'quotation_delivery_target')) {
                $table->string('quotation_delivery_target', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        $existing = array_values(array_filter(
            $this->columns,
            fn (string $col) => Schema::hasColumn('change_requests', $col)
        ));

        if (!empty($existing)) {
            Schema::table('change_requests', function (Blueprint $table) use ($existing) {
                $table->dropColumn($existing);
            });
        }
    }
};
