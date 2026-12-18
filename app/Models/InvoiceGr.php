<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvoiceGr extends Model
{
    use HasFactory;

    protected $table = 'invoice_grs';

    protected $fillable = [
        'invoice_id',
        'gr_number',
        'gr_file',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }
}
