<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class Invoice extends Model
{
    use HasFactory;

    protected $table = 'invoices';

    protected $fillable = [
        'change_request_id',
        'invoice_number',
        'term_name',
        'percentage',
        'nominal',
        'job_description',
        'invoice_date',
        'planned_payment_date',
        'actual_payment_date',
        'payment_status',
        'gr_file',
        'gr_number',
        'journal_file',
        'journal_number',
        'ba_file',
        'assisted_by',
        'assisted_at',
        'collection_notes',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'planned_payment_date' => 'date',
        'actual_payment_date' => 'date',
        'assisted_at' => 'datetime',
        'percentage' => 'decimal:2',
        'nominal' => 'decimal:2',
    ];

    // ── RELASI ──
    public function changeRequest()
    {
        return $this->belongsTo(ChangeRequest::class, 'change_request_id');
    }

    public function assistedByUser()
    {
        return $this->belongsTo(User::class, 'assisted_by');
    }

    public function grs()
    {
        return $this->hasMany(InvoiceGr::class, 'invoice_id')->orderBy('id');
    }

    public function changeRequestGrs()
    {
        return $this->belongsToMany(ChangeRequestGr::class, 'change_request_gr_invoice', 'invoice_id', 'change_request_gr_id')
            ->withTimestamps()
            ->orderBy('change_request_grs.id');
    }

    public function scopeActive($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('payment_status')
              ->orWhere('payment_status', '!=', 'cancelled');
        });
    }

    /**
     * Ambil daftar GR yang terhubung ke termin ini (mendukung many-to-many change_request_grs dengan fallback).
     */
    public function resolvedGrItems(): Collection
    {
        if (Schema::hasTable('change_request_grs') && Schema::hasTable('change_request_gr_invoice')) {
            $items = $this->relationLoaded('changeRequestGrs')
                ? $this->changeRequestGrs
                : $this->changeRequestGrs()->get();
            if ($items->isNotEmpty()) {
                return $items;
            }
        }

        if (Schema::hasTable('invoice_grs')) {
            $items = $this->relationLoaded('grs') ? $this->grs : $this->grs()->get();
            if ($items->isNotEmpty()) {
                return $items;
            }
        }

        if (!empty($this->gr_number) || !empty($this->gr_file)) {
            return collect([
                (object) [
                    'id' => null,
                    'gr_number' => $this->gr_number,
                    'gr_file' => $this->gr_file,
                ],
            ]);
        }

        return collect();
    }

    /**
     * Cek apakah termin ini sudah memiliki minimal 1 Data GR dengan file bukti GR yang terunggah.
     */
    public function hasUploadedGr(): bool
    {
        return $this->resolvedGrItems()->contains(fn ($gr) => !empty($gr->gr_file));
    }

    /**
     * Status pembayaran dianggap Lunas jika bukti pembayaran termin (journal_file) sudah diunggah.
     */
    public function hasPaymentProof(): bool
    {
        return !empty($this->journal_file);
    }

    /**
     * Definisi kanonikal "Lunas" di seluruh dashboard, laporan, dan logika penyelesaian CR.
     */
    public function isPaid(): bool
    {
        return strtolower((string) ($this->payment_status ?? 'pending')) !== 'cancelled' && $this->hasPaymentProof();
    }
}