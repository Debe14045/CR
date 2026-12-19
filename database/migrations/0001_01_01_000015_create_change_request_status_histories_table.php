<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('change_request_status_histories', function (Blueprint $table) {
            $table->id();
            // "set null" + salinan kode/nama: jejak tetap ada walau CR atau akun pelakunya dihapus.
            $table->foreignId('change_request_id')->nullable()->constrained('change_requests')->nullOnDelete();
            $table->string('kode_cr')->nullable()->index();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('user_role')->nullable();
            $table->text('note')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('change_request_status_histories');
    }
};
