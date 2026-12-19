<?php

namespace App\Models;

use App\Support\SafeHtml;
use Closure;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ChangeRequest extends Model
{
    use HasFactory;

    public const RATE_PER_MINDESK = 1500000; // Standar IDR 1.500.000 per mandays

    /** Urutan tahap teknis. */
    private const TECHNICAL_STEPS = [
        'development' => 1,
        'dikerjakan' => 1,
        'develop' => 1,
        'sit' => 2,
        'uat' => 3,
        'training' => 4,
        'awaiting_golive_validation' => 5,
        'golive' => 5,
        'invoicing' => 6,
        'selesai' => 7,
    ];

    /** Tahap berikutnya yang diizinkan. Training opsional, jadi UAT boleh langsung Go-Live. */
    private const NEXT_STATUSES = [
        'development' => ['sit'],
        'sit' => ['uat'],
        'uat' => ['training', 'golive'],
        'training' => ['golive'],
        'golive' => ['invoicing', 'selesai'],
        'invoicing' => ['selesai'],
        'selesai' => [],
    ];

    private const REVIEW_STATUSES = ['diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis'];
    private const APPROVAL_STATUSES = ['awaiting_pmh', 'review_pmh'];
    private const RETURNED_STATUSES = ['ditolak', 'revision_needed'];
    private const APPROVED_STATUSES = ['validated', 'disetujui', 'quotation'];

    /** Tahap yang ditampilkan pada stepper progres. */
    public const FLOW_STAGES = [
        1 => 'Diajukan',
        2 => 'Review PM',
        3 => 'Approval PM Head',
        4 => 'Quotation',
        5 => 'Development',
        6 => 'Invoice',
    ];

    /** Catatan opsional untuk riwayat status pada penyimpanan berikutnya (tidak disimpan di tabel CR). */
    public ?string $statusNote = null;

    protected $table = 'change_requests';

    protected $fillable = [
        'kode_cr',
        'user_id',
        'client_id',
        'project_id',
        'pm_id',
        'judul',
        'prioritas',
        'deskripsi',
        'alasan',
        'catatan_pengajuan',
        'tanggal_pengajuan',
        'target_selesai',
        'dokumen_cr',          // Path file upload PDF dokumen CR utama
        'dokumen_link',        // Tautan Google Drive/Docs sebagai pengganti atau pelengkap PDF
        'dokumen_lainnya',     // Path file upload dokumen pendukung opsional
        'solution_paper_required',
        'solution_paper_file', // Path file upload PDF Solution Paper dari PM
        'mindesk_analisis',
        'mindesk_development',
        'mindesk_testing',
        'catatan_analisis',
        'harga_penawaran',
        'biaya_pengerjaan',
        'quotation_file',
        'pmh_approved_at',
        'pmh_approved_by',
        'catatan_approval',
        'catatan_revisi',
        'reject_reason',
        'status',
        'berita_acara_file',
        'berita_acara_no',
        'berita_acara_date',
        'cr_owner',
        'quotation_date',
        'quotation_valid_until',
        'quotation_delivery_method',
        'quotation_delivery_target',
    ];

    protected $casts = [
        'tanggal_pengajuan' => 'date',
        'target_selesai' => 'date',
        'berita_acara_date' => 'date',
        'quotation_date' => 'date',
        'quotation_valid_until' => 'date',
        'pmh_approved_at' => 'datetime',
        'solution_paper_required' => 'boolean',
        'harga_penawaran' => 'decimal:2',
        'biaya_pengerjaan' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (ChangeRequest $cr) {
            if ($cr->project_id) {
                $cr->pm_id = Project::whereKey($cr->project_id)->value('pm_id');
            } else {
                $cr->pm_id = null;
            }
        });

        static::saved(function (ChangeRequest $cr) {
            if ($cr->wasRecentlyCreated || $cr->wasChanged('project_id')) {
                $cr->syncPmsFromProject();
            }
        });

        // Jejak audit: setiap perubahan status dicatat, dari bagian mana pun di aplikasi.
        static::created(fn (ChangeRequest $cr) => ChangeRequestStatusHistory::record($cr, null, (string) ($cr->status ?? 'draft')));

        static::updated(function (ChangeRequest $cr) {
            if ($cr->wasChanged('status')) {
                ChangeRequestStatusHistory::record($cr, $cr->getOriginal('status'), (string) $cr->status, $cr->statusHistoryNote());
            }
            $cr->statusNote = null;
        });

        static::deleting(function (ChangeRequest $cr) {
            ChangeRequestStatusHistory::record($cr, $cr->status, ChangeRequestStatusHistory::DELETED);
        });
    }

    /** Status dan riwayatnya disimpan dalam satu transaksi: keduanya berhasil atau keduanya batal. */
    public function save(array $options = [])
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }

    /**
     * Jalankan satu langkah alur kerja dalam transaksi dengan baris CR terkunci, sehingga dua
     * keputusan yang datang bersamaan diproses bergantian dan sama-sama melihat status terbaru.
     */
    public function lockedTransaction(Closure $callback): mixed
    {
        return DB::transaction(function () use ($callback) {
            static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $this->refresh();

            return $callback($this);
        });
    }

    /** Simpan CR baru dengan kode otomatis; diulang bila kodenya baru saja dipakai request lain. */
    public static function createWithKode(array $attributes): self
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => static::create(['kode_cr' => static::nextKode()] + $attributes));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    /** Kode milik CR yang sudah dihapus tidak dipakai lagi agar riwayatnya tidak tercampur. */
    private static function nextKode(): string
    {
        $number = (int) static::max('id');
        do {
            $kode = 'CR-' . date('Y') . '-' . str_pad((string) ++$number, 4, '0', STR_PAD_LEFT);
        } while (
            static::where('kode_cr', $kode)->exists()
            || ChangeRequestStatusHistory::where('kode_cr', $kode)->exists()
        );

        return $kode;
    }

    private function statusHistoryNote(): ?string
    {
        if ($this->statusNote) {
            return $this->statusNote;
        }

        return match (true) {
            $this->status === 'ditolak' => $this->reject_reason,
            $this->status === 'validated' => $this->catatan_approval,
            $this->wasChanged('catatan_revisi') => $this->catatan_revisi,
            default => null,
        };
    }

    /** Detail CR berupa HTML dari editor, selalu disaring sebelum disimpan. */
    protected function deskripsi(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => SafeHtml::clean($value));
    }

    // ── RELASI ──
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * PM utama CR (selalu disinkronkan dengan projects.pm_id).
     */
    public function pm()
    {
        return $this->belongsTo(User::class, 'pm_id');
    }

    /**
     * Seluruh PM (maksimal 2 PM) yang bertanggung jawab atas CR ini, sinkron dengan project_pm.
     */
    public function pms()
    {
        return $this->belongsToMany(User::class, 'change_request_pm', 'change_request_id', 'pm_id')->withTimestamps();
    }

    /**
     * Ambil koleksi PM yang bertanggung jawab pada CR ini (dengan fallback ke PM proyek).
     */
    public function assignedPms(): Collection
    {
        $this->loadMissing(['pms.pegawai', 'pm.pegawai', 'project.pms.pegawai', 'project.pm.pegawai']);

        if ($this->pms->isNotEmpty()) {
            $primaryId = $this->pm_id ?: $this->project?->pm_id;
            if ($primaryId && $this->pms->contains('id', $primaryId)) {
                return $this->pms->sortBy(fn ($u) => (int) $u->id === (int) $primaryId ? 0 : 1)->values();
            }

            return $this->pms->values();
        }

        if ($this->pm) {
            return collect([$this->pm]);
        }

        if ($this->project) {
            return $this->project->assignedPms();
        }

        return collect();
    }

    /**
     * Sinkronkan pm_id dan pivot change_request_pm dari proyek induknya.
     */
    public function syncPmsFromProject(?Project $project = null): void
    {
        $project = $project ?: ($this->project_id ? Project::with('pms')->find($this->project_id) : null);

        if (!$project) {
            if ($this->pm_id !== null) {
                $this->pm_id = null;
                $this->saveQuietly();
            }
            $this->pms()->sync([]);
            return;
        }

        $pmIds = $project->pms->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (empty($pmIds) && $project->pm_id) {
            $pmIds = [(int) $project->pm_id];
        }
        $pmIds = array_slice(array_values(array_unique($pmIds)), 0, 2);
        $primaryPmId = $project->pm_id ? (int) $project->pm_id : ($pmIds[0] ?? null);

        if ((int) $this->pm_id !== (int) $primaryPmId || ($this->pm_id === null) !== ($primaryPmId === null)) {
            $this->pm_id = $primaryPmId;
            $this->saveQuietly();
        }

        $this->pms()->sync($pmIds);
    }

    /**
     * Batasi query hanya pada CR yang boleh dilihat user (klien hanya melihat CR perusahaannya sendiri).
     */
    public function scopeVisibleTo($query, ?User $user)
    {
        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isClient()) {
            $clientId = $user->clientPic?->client_id;
            return $clientId
                ? $query->where('client_id', $clientId)
                : $query->where('user_id', $user->id);
        }

        // Draft di sisi internal hanya milik pembuatnya; admin melihat semua (sama dengan policy `view`).
        if (!$user->isAdmin()) {
            $query->where(fn ($q) => $q->where('status', '!=', 'draft')->orWhere('user_id', $user->id));
        }

        return $query;
    }

    /**
     * Pencarian tanpa membedakan huruf besar/kecil (ILIKE di PostgreSQL).
     * Proyek dan klien dicocokkan lewat ANY(ARRAY(...)), bukan EXISTS, agar index trigram tetap terpakai.
     */
    public function scopeSearch($query, ?string $search)
    {
        return $query->when($search !== null, fn ($q) => $q->where(fn ($sub) => $sub
            ->whereLike('judul', "%{$search}%")
            ->orWhereLike('kode_cr', "%{$search}%")
            ->orWhereLike('deskripsi', "%{$search}%")
            ->orWhereRaw('project_id = ANY(ARRAY(SELECT id FROM projects WHERE nama_proyek ILIKE ?))', ["%{$search}%"])
            ->orWhereRaw('client_id = ANY(ARRAY(SELECT id FROM clients WHERE company ILIKE ?))', ["%{$search}%"])));
    }

    /** Urutkan berdasarkan kolom yang diizinkan; selain itu pengajuan terbaru lebih dulu. */
    public function scopeSorted($query, mixed $sort, mixed $direction)
    {
        $column = match ($sort) {
            'kode_cr', 'judul', 'tanggal_pengajuan', 'status', 'prioritas', 'updated_at' => $sort,
            'klien' => Client::select('company')->whereColumn('clients.id', 'change_requests.client_id'),
            default => null,
        };

        if ($column === null) {
            return $query->orderByDesc('created_at')->orderByDesc('id');
        }

        return $query->orderBy($column, $direction === 'desc' ? 'desc' : 'asc')->orderByDesc('id');
    }

    public function statusHistories()
    {
        return $this->hasMany(ChangeRequestStatusHistory::class, 'change_request_id')->orderBy('id');
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class, 'change_request_id')->orderBy('id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class, 'change_request_id');
    }

    public function pmhApprover()
    {
        return $this->belongsTo(User::class, 'pmh_approved_by');
    }

    // ── ATURAN ALUR STATUS ──
    private function inStatus(array ...$groups): bool
    {
        return in_array(strtolower((string) $this->status), array_merge(...$groups), true);
    }

    /** PM boleh mengisi / mengulang verifikasi: sebelum diputuskan PM Head, atau setelah dikembalikan. */
    public function canBeAnalyzed(): bool
    {
        return $this->inStatus(self::REVIEW_STATUSES, self::APPROVAL_STATUSES, self::RETURNED_STATUSES);
    }

    public function isAwaitingPmhDecision(): bool
    {
        return $this->inStatus(self::APPROVAL_STATUSES);
    }

    /** Sudah disetujui PM Head tetapi belum masuk pengerjaan. */
    public function isAwaitingQuotation(): bool
    {
        return $this->inStatus(self::APPROVED_STATUSES);
    }

    /** Quotation sudah tersedia untuk disetujui klien. */
    public function canAcceptQuotation(): bool
    {
        return strtolower((string) $this->status) === 'quotation'
            || ($this->isAwaitingQuotation() && (float) $this->harga_penawaran > 0);
    }

    /**
     * Status yang boleh dipilih di form Status CR dan DevBoard, diawali status saat ini
     * (untuk menambah catatan atau berita acara tanpa berpindah tahap).
     * Approval dan quotation punya aksi sendiri sehingga tidak ada di sini.
     *
     * @return list<string>
     */
    public function allowedStatuses(): array
    {
        $current = strtolower((string) $this->status);

        return match (true) {
            isset(self::TECHNICAL_STEPS[$current]) => $this->technicalStatuses($current),
            $current === 'diajukan' => ['awaiting_pm', 'analisa', 'ditolak'],
            $current === 'awaiting_pm' => ['awaiting_pm', 'analisa', 'ditolak'],
            $this->inStatus(self::REVIEW_STATUSES) => ['analisa', 'ditolak'],
            $this->inStatus(self::RETURNED_STATUSES) => ['analisa'],
            $this->canAcceptQuotation() => ['development'],
            default => [],
        };
    }

    private function technicalStatuses(string $current): array
    {
        $current = match ($current) {
            'dikerjakan', 'develop' => 'development',
            'awaiting_golive_validation' => 'golive',
            default => $current,
        };

        return [$current, ...self::NEXT_STATUSES[$current]];
    }

    public function canMoveTo(string $target): bool
    {
        return in_array($target, $this->allowedStatuses(), true);
    }

    public function isBackwardMove(string $target): bool
    {
        $current = self::TECHNICAL_STEPS[strtolower((string) $this->status)] ?? null;

        return $current !== null && (self::TECHNICAL_STEPS[$target] ?? PHP_INT_MAX) < $current;
    }

    /** Nomor tahap pada FLOW_STAGES. CR yang ditolak berhenti di tahap yang menolaknya. */
    public function flowStage(): int
    {
        return match (true) {
            strtolower((string) $this->status) === 'ditolak' => $this->totalMindesk() > 0 ? 3 : 2,
            $this->isReadyForInvoicing(), $this->inStatus(['awaiting_golive_validation']) => 6,
            $this->inStatus(array_keys(self::TECHNICAL_STEPS)) => 5,
            $this->inStatus(self::APPROVED_STATUSES) => 4,
            $this->inStatus(self::APPROVAL_STATUSES, ['revision_needed']) => 3,
            $this->inStatus(['awaiting_pm', 'analisa', 'analysis', 'dianalisis']) => 2,
            default => 1,
        };
    }

    public function isReturned(): bool
    {
        return $this->inStatus(self::RETURNED_STATUSES);
    }

    // ── HELPER METHODS ──
    public function statusBadgeConfig(): array
    {
        return match (strtolower($this->status ?? '')) {
            'draft' => [
                'text' => 'Draft',
                'bg' => '#F1F5F9',
                'color' => '#64748B',
            ],
            'diajukan' => [
                'text' => 'Diajukan',
                'bg' => '#FEF3C7',
                'color' => '#D97706',
            ],
            'awaiting_pm', 'analisa', 'dianalisis', 'analysis' => [
                'text' => 'Review PM',
                'bg' => '#DBEAFE',
                'color' => '#2563EB',
            ],
            'awaiting_pmh', 'review_pmh' => [
                'text' => 'Approval PM Head',
                'bg' => '#E0E7FF',
                'color' => '#4F46E5',
            ],
            'revision_needed' => [
                'text' => 'Revisi PM Head',
                'bg' => '#FFEDD5',
                'color' => '#C2410C',
            ],
            'validated', 'disetujui' => [
                'text' => auth()->user()?->isPresales() ? 'Menunggu Quotation' : 'Disetujui',
                'bg' => auth()->user()?->isPresales() ? '#FEF9C3' : '#DCFCE7',
                'color' => auth()->user()?->isPresales() ? '#CA8A04' : '#16A34A',
            ],
            'quotation' => [
                'text' => 'Quotation',
                'bg' => '#FEF9C3',
                'color' => '#CA8A04',
            ],
            'development', 'dikerjakan', 'develop' => [
                'text' => 'Develop',
                'bg' => '#EDE9FE',
                'color' => '#7C3AED',
            ],
            'sit' => [
                'text' => 'SIT',
                'bg' => '#FCE7F3',
                'color' => '#DB2777',
            ],
            'uat' => [
                'text' => 'UAT',
                'bg' => '#FCE7F3',
                'color' => '#DB2777',
            ],
            'training' => [
                'text' => 'Training',
                'bg' => '#CCFBF1',
                'color' => '#0F766E',
            ],
            'golive', 'go-live', 'go_live' => [
                'text' => 'Go-Live',
                'bg' => '#D1FAE5',
                'color' => '#059669',
            ],
            'invoicing' => [
                'text' => 'Invoicing',
                'bg' => '#CFFAFE',
                'color' => '#0891B2',
            ],
            'selesai' => [
                'text' => 'Selesai',
                'bg' => '#D1FAE5',
                'color' => '#059669',
            ],
            'ditolak' => [
                'text' => 'Ditolak',
                'bg' => '#FEE2E2',
                'color' => '#DC2626',
            ],
            default => [
                'text' => ucfirst($this->status ?? 'Diajukan'),
                'bg' => '#FEF3C7',
                'color' => '#D97706',
            ],
        };
    }

    /** Label status CR ini, atau label status lain bila diberikan. */
    public function statusLabel(?string $status = null): string
    {
        $status ??= (string) $this->status;

        return match (strtolower($status)) {
            'draft' => 'Draft',
            'diajukan' => 'Diajukan',
            'awaiting_pm' => 'Menunggu Review PM',
            'analisa', 'dianalisis' => 'Analisa',
            'awaiting_pmh' => 'Menunggu Approval PM Head',
            'validated', 'disetujui' => 'Disetujui',
            'quotation' => 'Quotation',
            'development', 'dikerjakan' => 'Sedang Dikerjakan (Development)',
            'sit' => 'SIT (System Integration Testing)',
            'uat' => 'UAT (User Acceptance Testing)',
            'training' => 'Training',
            'golive' => 'Go-Live',
            'selesai' => 'Selesai',
            'invoicing' => 'Invoicing',
            'ditolak' => 'Ditolak',
            default => ucfirst($status),
        };
    }

    public function isPmhApproved(): bool
    {
        $status = strtolower($this->status ?? '');
        if (in_array($status, ['draft', 'diajukan', 'awaiting_pm', 'analisa', 'dianalisis', 'awaiting_pmh', 'revision_needed', 'ditolak'])) {
            return false;
        }

        return !is_null($this->pmh_approved_at) || in_array($status, ['validated', 'disetujui', 'quotation', 'development', 'dikerjakan', 'sit', 'uat', 'training', 'golive', 'selesai', 'invoicing']);
    }

    public function canBeQuoted(): bool
    {
        return $this->isPmhApproved();
    }

    public function isReadyForInvoicing(): bool
    {
        return in_array(strtolower((string)$this->status), ['golive', 'go-live', 'go_live', 'selesai', 'invoicing']);
    }

    public function totalMindesk(): int
    {
        return (int) ($this->mindesk_analisis ?? 0) + (int) ($this->mindesk_development ?? 0) + (int) ($this->mindesk_testing ?? 0);
    }

    public function saranHargaPenawaran(): float
    {
        $totalMandays = (int)($this->mindesk_analisis ?? 0) + (int)($this->mindesk_development ?? 0) + (int)($this->mindesk_testing ?? 0);
        return (float)($totalMandays * self::RATE_PER_MINDESK);
    }
}