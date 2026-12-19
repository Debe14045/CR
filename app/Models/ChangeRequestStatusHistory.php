<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Jejak audit perubahan status CR. Hanya bisa ditambah, tidak bisa diubah / dihapus lewat aplikasi.
 * Query yang melewati model (DB::table, update massal) ditolak trigger PostgreSQL di migrasi 000019.
 */
class ChangeRequestStatusHistory extends Model
{
    public const DELETED = 'dihapus';

    public const UPDATED_AT = null;

    protected $fillable = [
        'change_request_id',
        'kode_cr',
        'from_status',
        'to_status',
        'user_id',
        'user_name',
        'user_role',
        'note',
        'ip_address',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat status CR tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Riwayat status CR tidak boleh dihapus.'));
    }

    public static function record(ChangeRequest $cr, ?string $from, string $to, ?string $note = null): self
    {
        $user = auth()->user();

        return static::create([
            'change_request_id' => $cr->id,
            'kode_cr' => $cr->kode_cr,
            'from_status' => $from,
            'to_status' => $to,
            'user_id' => $user?->id,
            'user_name' => $user?->name ?? 'Sistem',
            'user_role' => $user?->activeRole(),
            'note' => $note,
            'ip_address' => $user ? request()->ip() : null,
        ]);
    }

    public function changeRequest()
    {
        return $this->belongsTo(ChangeRequest::class);
    }

    public static function label(?string $status): string
    {
        return match ($status) {
            null, '' => '-',
            self::DELETED => 'Dihapus',
            default => (new ChangeRequest(['status' => $status]))->statusLabel(),
        };
    }
}
