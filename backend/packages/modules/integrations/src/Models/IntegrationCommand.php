<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Integrations\Enums\CommandStatus;
use Illuminate\Database\Eloquent\Model;

class IntegrationCommand extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'device_id',
        'type',
        'payload',
        'status',
        'attempts',
        'last_error',
        'requested_by',
        'sent_at',
        'acked_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'status' => CommandStatus::class,
        'attempts' => 'integer',
        'sent_at' => 'datetime',
        'acked_at' => 'datetime',
    ];
}
