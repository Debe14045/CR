<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('projects')) {
            Schema::table('projects', function (Blueprint $table) {
                if (!Schema::hasColumn('projects', 'status')) {
                    $table->string('status', 30)->default('active')->after('deskripsi');
                }
                if (!Schema::hasColumn('projects', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('status');
                }
            });
        }

        if (Schema::hasTable('change_requests')) {
            Schema::table('change_requests', function (Blueprint $table) {
                if (!Schema::hasColumn('change_requests', 'verified_by')) {
                    $table->foreignId('verified_by')->nullable()->after('catatan_analisis')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('change_requests', 'verified_at')) {
                    $table->timestamp('verified_at')->nullable()->after('verified_by');
                }
                if (!Schema::hasColumn('change_requests', 'terms_sent_at')) {
                    $table->timestamp('terms_sent_at')->nullable()->after('quotation_file');
                }
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('invoices', 'assisted_by')) {
                    $table->foreignId('assisted_by')->nullable()->after('ba_file')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('invoices', 'assisted_at')) {
                    $table->timestamp('assisted_at')->nullable()->after('assisted_by');
                }
                if (!Schema::hasColumn('invoices', 'collection_notes')) {
                    $table->text('collection_notes')->nullable()->after('assisted_at');
                }
            });
        }

        if (!Schema::hasTable('change_request_status_logs')) {
            Schema::create('change_request_status_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('change_request_id')->constrained('change_requests')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('from_status', 60)->nullable();
                $table->string('to_status', 60);
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('change_request_status_logs');

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (Schema::hasColumn('invoices', 'assisted_by')) {
                    $table->dropConstrainedForeignId('assisted_by');
                }
                if (Schema::hasColumn('invoices', 'assisted_at')) {
                    $table->dropColumn('assisted_at');
                }
                if (Schema::hasColumn('invoices', 'collection_notes')) {
                    $table->dropColumn('collection_notes');
                }
            });
        }

        if (Schema::hasTable('change_requests')) {
            Schema::table('change_requests', function (Blueprint $table) {
                if (Schema::hasColumn('change_requests', 'verified_by')) {
                    $table->dropConstrainedForeignId('verified_by');
                }
                if (Schema::hasColumn('change_requests', 'verified_at')) {
                    $table->dropColumn('verified_at');
                }
                if (Schema::hasColumn('change_requests', 'terms_sent_at')) {
                    $table->dropColumn('terms_sent_at');
                }
            });
        }

        if (Schema::hasTable('projects')) {
            Schema::table('projects', function (Blueprint $table) {
                if (Schema::hasColumn('projects', 'is_active')) {
                    $table->dropColumn('is_active');
                }
                if (Schema::hasColumn('projects', 'status')) {
                    $table->dropColumn('status');
                }
            });
        }
    }
};

