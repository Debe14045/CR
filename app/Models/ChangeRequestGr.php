<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChangeRequestGr extends Model
{
    use HasFactory;

    protected $table = 'change_request_grs';

    protected $fillable = [
        'change_request_id',
        'gr_number',
        'gr_file',
    ];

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
