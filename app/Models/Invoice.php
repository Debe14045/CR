<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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
        'catatan_penagihan',
        'assisted_by',
        'assisted_at',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'planned_payment_date' => 'date',
        'actual_payment_date' => 'date',
        'assisted_at' => 'datetime',
        'percentage' => 'decimal:2',
        'nominal' => 'decimal:2',
    ];

    /** Sudah ada bukti penagihan: dokumen atau nomor GR. */
    public function hasDocuments(): bool
    {
        return (bool) ($this->gr_file || $this->gr_number || $this->journal_file || $this->ba_file);
    }

    /** Sudah diterbitkan ke klien (tanggal invoice terisi). */
    public function isIssued(): bool
    {
        return $this->invoice_date !== null;
    }

    /** Invoice yang tidak boleh dihapus saat termin direvisi. */
    public function isProtected(): bool
    {
        return $this->payment_status === 'paid' || $this->isIssued() || $this->hasDocuments();
    }

    // ── RELASI ──
    public function changeRequest()
    {
        return $this->belongsTo(ChangeRequest::class, 'change_request_id');
    }

    /** PM Head yang terakhir mendampingi penagihan. */
    public function assistant()
    {
        return $this->belongsTo(User::class, 'assisted_by');
    }
}