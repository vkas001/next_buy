<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class IntegrationSyncRun extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'device_id',
        'direction',
        'status',
        'stats',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'stats' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
