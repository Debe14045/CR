<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChangeRequestStatusLog extends Model
{
    use HasFactory;

    protected $table = 'change_request_status_logs';

    protected $fillable = [
        'change_request_id',
        'user_id',
        'from_status',
        'to_status',
        'notes',
    ];

    public function changeRequest()
    {
        return $this->belongsTo(ChangeRequest::class, 'change_request_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

