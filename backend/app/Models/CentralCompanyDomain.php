<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A domain bound to a company (central tier).
 *
 * Lives in the central database (like stancl's `domains` table) because host
 * resolution runs BEFORE tenancy is initialized — a per-tenant table could
 * never be queried at that point. `tenant_id` + `company_id` identify the
 * company; `domain` is globally unique and may never also exist in stancl's
 * tenant-level `domains` table (cross-table exclusivity).
 */
class CentralCompanyDomain extends Model
{
    protected $table = 'company_domains';

    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }

    protected $fillable = [
        'tenant_id',
        'company_id',
        'domain',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
