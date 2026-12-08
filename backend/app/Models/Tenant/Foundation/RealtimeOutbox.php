<?php

namespace App\Models\Tenant\Foundation;

use App\Models\Company;
use Ibiz\Modules\Setup\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RealtimeOutbox extends Model
{
    protected $table = 'realtime_outbox';

    protected $fillable = [
        'event_id',
        'event_type',
        'tenant_id',
        'company_id',
        'branch_id',
        'module_key',
        'entity_type',
        'entity_id',
        'action',
        'actor_user_id',
        'payload',
        'status',
        'attempts',
        'available_at',
        'sent_at',
        'failed_at',
        'error',
    ];

    protected $casts = [
        'payload' => 'array',
        'available_at' => 'datetime',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function getConnectionName()
    {
        return tenancy()->initialized ? 'tenant' : null;
    }
}

