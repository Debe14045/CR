<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_CLIENT = 'client';
    public const ROLE_PM = 'pm';
    public const ROLE_PMH = 'pmh';
    public const ROLE_PRESALES = 'presales';

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role', // 'admin', 'client', 'pm', 'pmh', 'presales'
        'phone',
        'can_act_as_pm', // Flag khusus PMH yang bisa merangkap PM (0 atau 1)
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected static function booted(): void
    {
        // Ganti password (oleh siapa pun) memutus "ingat saya" dan sesi lain milik akun ini.
        static::updating(function (User $user) {
            if ($user->isDirty('password')) {
                $user->setRememberToken(Str::random(60));
            }
        });

        static::updated(function (User $user) {
            if ($user->wasChanged('password') && config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->where('id', '!=', session()->getId())
                    ->delete();
            }
        });

        // Hapus CR lewat model (bukan cascade database) agar penghapusannya tercatat di riwayat status.
        static::deleting(fn (User $user) => $user->changeRequests()->get()->each->delete());
    }

    /** Password awal akun PIC klien yang dibuat admin. */
    public const DEFAULT_PIC_PASSWORD = '12345678';

    /** Password acak untuk akun baru, ditampilkan sekali ke admin. */
    public static function generatePassword(): string
    {
        return Str::password(12, symbols: false);
    }

    public function isDeactivated(): bool
    {
        return $this->pegawai !== null && !$this->pegawai->is_active;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'can_act_as_pm' => 'boolean',
        ];
    }

    /**
     * Email selalu disimpan dalam bentuk huruf kecil tanpa spasi, sehingga email yang
     * dimasukkan admin (mis. "Budi@ITPI.co.id ") bisa langsung dipakai login apa pun kapitalisasinya.
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => static::normalizeEmail($value));
    }

    public static function normalizeEmail(?string $email): ?string
    {
        return $email === null ? null : Str::lower(trim($email));
    }

    /** Cari akun berdasarkan email tanpa membedakan huruf besar/kecil (termasuk data lama). */
    public static function findByEmail(?string $email): ?self
    {
        $email = static::normalizeEmail($email);

        return $email ? static::whereRaw('LOWER(TRIM(email)) = ?', [$email])->first() : null;
    }

    public static function emailTaken(?string $email, ?int $ignoreUserId = null): bool
    {
        $email = static::normalizeEmail($email);
        if (!$email) {
            return false;
        }

        return static::whereRaw('LOWER(TRIM(email)) = ?', [$email])
            ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->exists();
    }

    // ── RELASI ──
    public function pegawai()
    {
        return $this->hasOne(Pegawai::class, 'user_id');
    }

    public function clientPic()
    {
        return $this->hasOne(ClientPic::class, 'user_id');
    }

    public function client()
    {
        return $this->hasOneThrough(Client::class, ClientPic::class, 'user_id', 'id', 'id', 'client_id');
    }

    public function changeRequests()
    {
        return $this->hasMany(ChangeRequest::class, 'user_id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class, 'user_id');
    }

    /**
     * Daftar proyek di mana user ini menjadi PM utama (projects.pm_id).
     */
    public function managedProjects()
    {
        return $this->hasMany(Project::class, 'pm_id');
    }

    /**
     * Daftar seluruh proyek yang ditanggungjawabi user ini sebagai PM (relasi many-to-many project_pm).
     */
    public function projectsAsPm()
    {
        return $this->belongsToMany(Project::class, 'project_pm', 'pm_id', 'project_id')->withTimestamps();
    }

    /**
     * Daftar seluruh Change Request yang ditanggungjawabi user ini sebagai PM (relasi many-to-many change_request_pm).
     */
    public function changeRequestsAsPm()
    {
        return $this->belongsToMany(ChangeRequest::class, 'change_request_pm', 'pm_id', 'change_request_id')->withTimestamps();
    }

    /**
     * Ambil daftar user aktif yang dapat bertugas sebagai PM (role 'pm' atau 'pmh' yang merangkap PM).
     */
    public static function projectManagers(int|array|null $ensureIncludedIds = null)
    {
        $managers = static::with('pegawai')
            ->where(function ($q) {
                $q->where('role', self::ROLE_PM)
                  ->orWhere(function ($sub) {
                      $sub->where('role', self::ROLE_PMH)->where('can_act_as_pm', true);
                  });
            })
            ->where(function ($q) {
                $q->whereDoesntHave('pegawai')
                  ->orWhereHas('pegawai', function ($pq) {
                      $pq->where('is_active', true);
                  });
            })
            ->orderBy('name')
            ->get();

        // Saat edit proyek, pastikan PM lama yang masih terpasang (meski nonaktif) tetap muncul
        $extraIds = array_values(array_filter(is_array($ensureIncludedIds) ? $ensureIncludedIds : [$ensureIncludedIds]));
        if (!empty($extraIds)) {
            $missingIds = array_diff($extraIds, $managers->pluck('id')->all());
            if (!empty($missingIds)) {
                $existing = static::with('pegawai')->whereIn('id', $missingIds)->get();
                $managers = $managers->merge($existing);
            }
        }

        return $managers;
    }

    /**
     * Label jabatan/role ringkas untuk tampilan PM penanggung jawab.
     */
    public function pmRoleLabel(): string
    {
        if ($this->pegawai?->position) {
            return $this->pegawai->position;
        }

        return $this->role === self::ROLE_PMH ? 'PM Head (Merangkap PM)' : 'Project Manager';
    }

    // ── HELPER PENGCEKAN ROLE & PIC ──
    public function isClient(): bool
    {
        return $this->role === 'client';
    }

    public function isMarketingPic(): bool
    {
        return $this->isClient() && optional($this->clientPic)->role_type === 'marketing';
    }

    public function isProcurementPic(): bool
    {
        return $this->isClient() && optional($this->clientPic)->role_type === 'procurement';
    }

    public function isItPic(): bool
    {
        return $this->isClient() && optional($this->clientPic)->role_type === 'it';
    }

    public function isPm(): bool
    {
        return $this->activeRole() === self::ROLE_PM;
    }

    public function isPmh(): bool
    {
        return $this->activeRole() === self::ROLE_PMH;
    }

    public function isPresales(): bool
    {
        return $this->role === 'presales';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function canSwitchToPm(): bool
    {
        return $this->role === 'pmh' && (bool) $this->can_act_as_pm;
    }

    /**
     * Peran yang sedang berlaku dan menjadi dasar semua hak akses. Pilihan di sesi hanya dihiraukan
     * bila akun memang PM Head yang diizinkan merangkap PM.
     */
    public function activeRole(): string
    {
        if ($this->canSwitchToPm() && session('active_role') === self::ROLE_PM) {
            return self::ROLE_PM;
        }

        return $this->role === 'pm_head' ? self::ROLE_PMH : (string) $this->role;
    }

    /** Pengecekan role untuk otorisasi rute (middleware `role:`) dan policy, mengikuti peran aktif. */
    public function isRole(string $role): bool
    {
        $role = strtolower(trim($role));

        return $this->activeRole() === ($role === 'pm_head' ? self::ROLE_PMH : $role);
    }

    /**
     * Apakah user ini klien pemilik (perusahaan yang sama / pembuat) dari Change Request tertentu.
     */
    public function ownsChangeRequest(ChangeRequest $changeRequest): bool
    {
        if (!$this->isClient()) {
            return false;
        }

        $clientId = $this->clientPic?->client_id;
        if ($clientId) {
            return (int) $changeRequest->client_id === (int) $clientId;
        }

        return (int) $changeRequest->user_id === (int) $this->id;
    }
}
