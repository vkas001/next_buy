<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class IntegrationDeviceHealth extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'device_id',
        'checked_at',
        'status',
        'latency_ms',
        'detail',
    ];

    protected $casts = [
        'detail' => 'array',
        'checked_at' => 'datetime',
        'latency_ms' => 'integer',
    ];
}
