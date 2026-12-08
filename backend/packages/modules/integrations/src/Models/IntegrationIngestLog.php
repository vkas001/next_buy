<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Integrations\Enums\IngestStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only ingest audit trail (accepted / duplicate / rejected / unrouted).
 */
class IntegrationIngestLog extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'device_id',
        'definition_key',
        'external_punch_id',
        'employee_reference',
        'payload_hash',
        'received_at',
        'status',
        'reason',
        'payload',
    ];

    protected $casts = [
        'payload' => 'array',
        'status' => IngestStatus::class,
        'received_at' => 'datetime',
    ];
}
