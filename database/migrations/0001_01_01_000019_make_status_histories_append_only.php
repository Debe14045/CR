<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Riwayat status CR hanya bisa ditambah, juga untuk query yang melewati model Eloquent.
 * Satu-satunya perubahan yang lolos: foreign key `set null` saat CR atau akun pelakunya dihapus
 * (pg_trigger_depth() > 1 berarti dijalankan oleh PostgreSQL sendiri, bukan oleh query aplikasi).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_change_request_status_histories() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND pg_trigger_depth() > 1
                    AND to_jsonb(NEW) - 'change_request_id' - 'user_id' = to_jsonb(OLD) - 'change_request_id' - 'user_id' THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'Riwayat status CR tidak boleh diubah atau dihapus.';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER change_request_status_histories_append_only
                BEFORE UPDATE OR DELETE ON change_request_status_histories
                FOR EACH ROW EXECUTE FUNCTION protect_change_request_status_histories();

            CREATE TRIGGER change_request_status_histories_no_truncate
                BEFORE TRUNCATE ON change_request_status_histories
                FOR EACH STATEMENT EXECUTE FUNCTION protect_change_request_status_histories();
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS change_request_status_histories_append_only ON change_request_status_histories;
            DROP TRIGGER IF EXISTS change_request_status_histories_no_truncate ON change_request_status_histories;
            DROP FUNCTION IF EXISTS protect_change_request_status_histories();
            SQL);
    }
};
