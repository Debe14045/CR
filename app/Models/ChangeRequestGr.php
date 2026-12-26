<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ChangeRequestGr extends Model
{
    use HasFactory;

    protected $table = 'change_request_grs';

    protected $fillable = [
        'change_request_id',
        'gr_number',
        'gr_file',
    ];

    /**
     * Buat nomor GR otomatis dengan template: GR-(inisial pt)-(tahun pengajuan)-(nomer urut).
     */
    public static function generateGrNumber(ChangeRequest $changeRequest): string
    {
        $client = $changeRequest->relationLoaded('client')
            ? $changeRequest->client
            : $changeRequest->client()->first();

        $rawInitial = trim((string) ($client?->nickname ?? ''));
        if ($rawInitial === '') {
            $company = trim((string) preg_replace('/^(pt\.?|cv\.?|tbk\.?)\s+/i', '', (string) ($client?->company ?? '')));
            // Bersihkan karakter non-alfanumerik SEBELUM split kata agar token seperti "&" tidak menjadi inisial
            $tokens = array_values(array_filter(
                preg_split('/[^A-Za-z0-9]+/u', $company) ?: [],
                fn ($t) => $t !== ''
            ));
            if (count($tokens) >= 2) {
                $rawInitial = implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice($tokens, 0, 4)));
            } elseif (count($tokens) === 1) {
                $rawInitial = mb_substr($tokens[0], 0, 4);
            } else {
                $rawInitial = 'CR';
            }
        }

        $initial = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $rawInitial));
        if ($initial === '') {
            $initial = 'CR';
        }

        $year = $changeRequest->tanggal_pengajuan
            ? $changeRequest->tanggal_pengajuan->format('Y')
            : ($changeRequest->created_at ? $changeRequest->created_at->format('Y') : date('Y'));

        $prefix = "GR-{$initial}-{$year}-";

        // Hindari race condition di PostgreSQL saat berada di dalam transaksi
        if (DB::connection()->getDriverName() === 'pgsql' && DB::transactionLevel() > 0) {
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', [$prefix]);
        }

        $maxSeq = 0;

        $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        if (Schema::hasTable('change_request_grs')) {
            $existingNumbers = static::query()
                ->where('gr_number', $likeOp, $prefix . '%')
                ->pluck('gr_number');

            foreach ($existingNumbers as $num) {
                $suffix = substr((string) $num, strlen($prefix));
                if (ctype_digit($suffix)) {
                    $maxSeq = max($maxSeq, (int) $suffix);
                }
            }
        }

        if (Schema::hasTable('invoices')) {
            $legacyNumbers = Invoice::query()
                ->where('gr_number', $likeOp, $prefix . '%')
                ->pluck('gr_number');

            foreach ($legacyNumbers as $num) {
                $suffix = substr((string) $num, strlen($prefix));
                if (ctype_digit($suffix)) {
                    $maxSeq = max($maxSeq, (int) $suffix);
                }
            }
        }

        $nextSeq = $maxSeq + 1;
        $candidate = $prefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);

        if (Schema::hasTable('change_request_grs')) {
            while (static::query()->where('gr_number', $candidate)->exists()) {
                $nextSeq++;
                $candidate = $prefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
            }
        }

        return $candidate;
    }

    public function changeRequest()
    {
        return $this->belongsTo(ChangeRequest::class, 'change_request_id');
    }

    public function invoices()
    {
        return $this->belongsToMany(Invoice::class, 'change_request_gr_invoice', 'change_request_gr_id', 'invoice_id')
            ->withTimestamps()
            ->orderBy('invoices.id');
    }
}
