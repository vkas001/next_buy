<?php

namespace App\Models\Tenant\Cbms;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CbmsLog extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'document_type',
        'document_id',
        'action',
        'status',
        'request_payload',
        'response_code',
        'response_body',
        'error_message',
        'synced_at',
    ];

    protected $casts = [
        'request_payload' => 'array',
        'synced_at' => 'datetime',
    ];

    public function document(): MorphTo
    {
        return $this->morphTo();
    }
}
