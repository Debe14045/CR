<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ChangeRequest extends Model
{
    use HasFactory;

    public const RATE_PER_MINDESK = 1500000; // Standar IDR 1.500.000 per mandays

    /** Status saat CR masih dalam tahap draft atau verifikasi PM (belum diteruskan ke PM Head). */
    public const PM_VERIFICATION_STATUSES = [
        'draft',
        'diajukan',
        'awaiting_pm',
        'analisa',
        'analysis',
        'dianalisis',
    ];

    /** Status yang terlihat oleh Presales (hanya setelah disetujui PM Head: Quotation s/d Selesai). */
    public const PRESALES_VISIBLE_STATUSES = [
        'validated',
        'disetujui',
        'quotation',
        'development',
        'develop',
        'dikerjakan',
        'sit',
        'uat',
        'training',
        'deploying',
        'awaiting_golive_validation',
        'golive',
        'go-live',
        'go_live',
        'invoicing',
        'selesai',
    ];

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
        'dokumen_lainnya',     // Path file upload dokumen pendukung opsional
        'solution_paper_required',
        'solution_paper_file', // Path file upload PDF Solution Paper dari PM
        'mindesk_analisis',
        'mindesk_development',
        'mindesk_testing',
        'catatan_analisis',
        'verified_by',
        'verified_at',
        'harga_penawaran',
        'biaya_pengerjaan',
        'quotation_file',
        'terms_sent_at',
        'pmh_approved_at',
        'pmh_approved_by',
        'catatan_approval',
        'catatan_revisi',
        'reject_reason',
        'status',
        'berita_acara_file',
        'berita_acara_no',
        'berita_acara_date',
    ];

    protected $casts = [
        'tanggal_pengajuan' => 'date',
        'target_selesai' => 'date',
        'berita_acara_date' => 'date',
        'verified_at' => 'datetime',
        'terms_sent_at' => 'datetime',
        'pmh_approved_at' => 'datetime',
        'solution_paper_required' => 'boolean',
        'harga_penawaran' => 'decimal:2',
        'biaya_pengerjaan' => 'decimal:2',
    ];

    public ?string $statusLogNotes = null;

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

            if (\Illuminate\Support\Facades\Schema::hasTable('change_request_status_logs') && ($cr->wasRecentlyCreated || $cr->wasChanged('status'))) {
                ChangeRequestStatusLog::create([
                    'change_request_id' => $cr->id,
                    'user_id' => auth()->id() ?? $cr->user_id,
                    'from_status' => $cr->wasRecentlyCreated ? null : ($cr->getOriginal('status') ?: null),
                    'to_status' => (string) ($cr->status ?? 'draft'),
                    'notes' => $cr->statusLogNotes,
                ]);
                $cr->statusLogNotes = null;
            }
        });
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

    public function invoices()
    {
        return $this->hasMany(Invoice::class, 'change_request_id')->orderBy('id');
    }

    public function grs()
    {
        return $this->hasMany(ChangeRequestGr::class, 'change_request_id')->orderBy('id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class, 'change_request_id');
    }

    public function pmhApprover()
    {
        return $this->belongsTo(User::class, 'pmh_approved_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function statusLogs()
    {
        return $this->hasMany(ChangeRequestStatusLog::class, 'change_request_id')->orderBy('created_at')->orderBy('id');
    }

    // ── HELPER METHODS ──
    public function statusBadgeConfig(): array
    {
        if ($this->isFinished()) {
            return [
                'text' => 'Selesai',
                'bg' => '#D1FAE5',
                'color' => '#059669',
            ];
        }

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
                'text' => (session('active_role') === 'presales' || (auth()->check() && auth()->user()->role === 'presales')) ? 'Menunggu Quotation' : 'Disetujui',
                'bg' => (session('active_role') === 'presales' || (auth()->check() && auth()->user()->role === 'presales')) ? '#FEF9C3' : '#DCFCE7',
                'color' => (session('active_role') === 'presales' || (auth()->check() && auth()->user()->role === 'presales')) ? '#CA8A04' : '#16A34A',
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
            'deploying' => [
                'text' => 'Deploying',
                'bg' => '#EDE9FE',
                'color' => '#6D28D9',
            ],
            'awaiting_golive_validation' => [
                'text' => 'Validasi Go-Live',
                'bg' => '#CCFBF1',
                'color' => '#0F766E',
            ],
            'presales_review' => [
                'text' => 'Review Presales',
                'bg' => '#FEF9C3',
                'color' => '#CA8A04',
            ],
            'dibatalkan', 'cancelled' => [
                'text' => 'Dibatalkan',
                'bg' => '#F1F5F9',
                'color' => '#475569',
            ],
            'ditolak', 'rejected' => [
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

    public function statusLabel(): string
    {
        return match (strtolower((string) ($this->status ?? ''))) {
            'draft' => 'Draft',
            'diajukan' => 'Diajukan',
            'awaiting_pm' => 'Menunggu Review PM',
            'analisa', 'analysis', 'dianalisis' => 'Analisa',
            'awaiting_pmh', 'review_pmh' => 'Menunggu Approval PM Head',
            'revision_needed' => 'Perlu Revisi',
            'validated', 'disetujui' => 'Disetujui',
            'presales_review' => 'Review Presales',
            'quotation' => 'Quotation',
            'development', 'develop', 'dikerjakan' => 'Sedang Dikerjakan (Development)',
            'sit' => 'SIT (System Integration Testing)',
            'uat' => 'UAT (User Acceptance Testing)',
            'training' => 'Training',
            'deploying' => 'Deploying',
            'awaiting_golive_validation' => 'Validasi Go-Live',
            'golive', 'go-live', 'go_live' => 'Go-Live',
            'invoicing' => 'Invoicing',
            'selesai' => 'Selesai',
            'dibatalkan', 'cancelled' => 'Dibatalkan',
            'ditolak', 'rejected' => 'Ditolak',
            default => ucfirst((string) ($this->status ?? '-')),
        };
    }

    public function totalMindesk(): int
    {
        return (int) ($this->mindesk_analisis ?? 0)
            + (int) ($this->mindesk_development ?? 0)
            + (int) ($this->mindesk_testing ?? 0);
    }

    public function isPmhApproved(): bool
    {
        $status = strtolower((string) ($this->status ?? ''));
        if (in_array($status, ['draft', 'diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis', 'awaiting_pmh', 'review_pmh', 'revision_needed', 'ditolak', 'rejected', 'dibatalkan', 'cancelled'], true)) {
            return false;
        }

        return !is_null($this->pmh_approved_at) && !is_null($this->pmh_approved_by);
    }

    public function canBeQuoted(): bool
    {
        return $this->isPmhApproved();
    }

    public function isReadyForInvoicing(): bool
    {
        return in_array(strtolower((string)$this->status), ['golive', 'go-live', 'go_live', 'selesai', 'invoicing']);
    }

    public function isQuotationLocked(): bool
    {
        $statusKey = strtolower((string) $this->status);
        return in_array($statusKey, ['development', 'dikerjakan', 'develop', 'sit', 'uat', 'training', 'awaiting_golive_validation', 'golive', 'go-live', 'go_live', 'invoicing', 'selesai']);
    }

    public function isAllInvoicesPaid(): bool
    {
        $invoices = $this->relationLoaded('invoices') ? $this->invoices : $this->invoices()->get();
        $activeInvoices = $invoices->filter(fn ($inv) => strtolower((string) ($inv->payment_status ?? 'pending')) !== 'cancelled');
        return $activeInvoices->isNotEmpty() && $activeInvoices->every(fn ($inv) => $inv->isPaid());
    }

    /**
     * Sanitasi HTML deskripsi CR menggunakan DOMDocument allowlist (mencegah bypass regex XSS).
     */
    public static function sanitizeHtml(?string $rawHtml): string
    {
        $raw = (string) ($rawHtml ?? '');
        if (trim($raw) === '') {
            return '';
        }

        // Dekode entity terlebih dahulu jika konten tersimpan sebagai escaped HTML
        $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Jika tidak mengandung tag HTML, render aman sebagai teks dengan line break
        if ($decoded === strip_tags($decoded)) {
            return nl2br(e(trim($decoded)));
        }

        $allowedTags = [
            'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike',
            'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
            'blockquote', 'pre', 'code', 'hr', 'div', 'span',
            'table', 'thead', 'tbody', 'tr', 'th', 'td', 'a', 'img',
        ];
        $allowedAttrs = [
            'a' => ['href', 'title', 'target', 'rel'],
            'img' => ['src', 'alt', 'title', 'width', 'height'],
            'td' => ['colspan', 'rowspan'],
            'th' => ['colspan', 'rowspan'],
        ];

        $prevUseErrors = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><body><div id="__cr_root__">' . $decoded . '</div></body></html>';
        $dom->loadHTML(mb_encode_numericentity($wrapped, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        $root = $dom->getElementById('__cr_root__');
        if (!$root) {
            return nl2br(e(strip_tags($decoded)));
        }

        $cleanNode = function (\DOMNode $node) use (&$cleanNode, $allowedTags, $allowedAttrs): void {
            $children = [];
            foreach ($node->childNodes as $child) {
                $children[] = $child;
            }
            foreach ($children as $child) {
                if ($child->nodeType === XML_ELEMENT_NODE) {
                    /** @var \DOMElement $child */
                    $tag = strtolower($child->nodeName);
                    if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'meta', 'link', 'base'], true)) {
                        $node->removeChild($child);
                        continue;
                    }
                    if (!in_array($tag, $allowedTags, true)) {
                        $cleanNode($child);
                        while ($child->firstChild) {
                            $node->insertBefore($child->firstChild, $child);
                        }
                        $node->removeChild($child);
                        continue;
                    }

                    $allowedForTag = $allowedAttrs[$tag] ?? [];
                    $attrsToRemove = [];
                    foreach ($child->attributes as $attr) {
                        $attrName = strtolower($attr->nodeName);
                        if (!in_array($attrName, $allowedForTag, true)) {
                            $attrsToRemove[] = $attr->nodeName;
                            continue;
                        }
                        $attrVal = trim((string) $attr->nodeValue);
                        if (in_array($attrName, ['href', 'src'], true)) {
                            $compact = strtolower((string) preg_replace('/[\x00-\x20\x7f]+/', '', html_entity_decode($attrVal, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                            $isSafeRelative = str_starts_with($attrVal, '/') && !str_starts_with($attrVal, '//') && !str_starts_with($attrVal, '/\\');
                            $isSafeScheme = preg_match('/^(https?:|mailto:)/', $compact) === 1
                                || ($attrName === 'href' && str_starts_with($compact, '#'));
                            if (!$isSafeRelative && !$isSafeScheme) {
                                $attrsToRemove[] = $attr->nodeName;
                            }
                        }
                    }
                    foreach ($attrsToRemove as $rm) {
                        $child->removeAttribute($rm);
                    }
                    if ($tag === 'a' && $child->hasAttribute('target')) {
                        $child->setAttribute('target', '_blank');
                        $child->setAttribute('rel', 'noopener noreferrer');
                    }
                    $cleanNode($child);
                } elseif ($child->nodeType === XML_COMMENT_NODE) {
                    $node->removeChild($child);
                }
            }
        };

        $cleanNode($root);
        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $dom->saveHTML($child);
        }

        return trim($html);
    }

    public function isFinished(): bool
    {
        $statusKey = strtolower((string) ($this->status ?? ''));
        if (in_array($statusKey, ['draft', 'ditolak', 'rejected', 'dibatalkan', 'cancelled'], true)) {
            return false;
        }

        return $statusKey === 'selesai' || $this->isAllInvoicesPaid();
    }

    /**
     * Cek apakah seorang PM ditugaskan pada CR ini (pm_id utama atau pivot change_request_pm / project).
     */
    public function isAssignedToPm(User $user): bool
    {
        $uid = (int) $user->id;
        if ((int) ($this->pm_id ?? 0) === $uid) {
            return true;
        }
        return $this->assignedPms()->contains(fn ($u) => (int) $u->id === $uid);
    }

    /**
     * Batasi query Change Request khusus untuk PM yang bertanggung jawab (isolasi penuh antar-PM).
     */
    public function scopeForPm($query, User $user)
    {
        $uid = (int) $user->id;
        return $query->where(function ($q) use ($uid) {
            $q->where('pm_id', $uid)
              ->orWhereHas('pms', fn ($pq) => $pq->where('users.id', $uid));
        });
    }

    public function scopeVisibleForRole($query, string $role)
    {
        $normalizedRole = strtolower(trim($role));

        if (in_array($normalizedRole, ['pmh', 'pm_head'], true)) {
            return $query->whereNotIn(DB::raw("LOWER(COALESCE(status, ''))"), self::PM_VERIFICATION_STATUSES);
        }

        if ($normalizedRole === 'presales') {
            return $query->whereIn(DB::raw("LOWER(COALESCE(status, ''))"), self::PRESALES_VISIBLE_STATUSES);
        }

        return $query;
    }

    public function saranHargaPenawaran(): float
    {
        $totalMandays = (int)($this->mindesk_analisis ?? 0) + (int)($this->mindesk_development ?? 0) + (int)($this->mindesk_testing ?? 0);
        return (float)($totalMandays * self::RATE_PER_MINDESK);
    }
}