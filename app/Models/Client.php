<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Client extends Model
{
    use HasFactory;

    protected $table = 'clients';

    protected $fillable = [
        'company',
        'nickname',
        'address',
    ];

    protected static function booted(): void
    {
        // Database menolak menghapus klien yang punya CR; CR dihapus lewat model agar tercatat di riwayat status.
        static::deleting(fn (Client $client) => $client->changeRequests()->get()->each->delete());
    }

    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }

    // ── RELASI ──
    public function pics()
    {
        return $this->hasMany(ClientPic::class, 'client_id');
    }

    public function projects()
    {
        return $this->hasMany(Project::class, 'client_id');
    }

    public function changeRequests()
    {
        return $this->hasMany(ChangeRequest::class, 'client_id');
    }
}