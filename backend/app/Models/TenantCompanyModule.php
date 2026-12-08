<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-company module activation pivot.
 *
 * Lives in the central DB. A row means "this module is enabled for this
 * tenant's company". The company_id is a logical reference (the company row
 * lives in the tenant DB — no cross-database FK).
 */
class TenantCompanyModule extends Model
{
    use HasFactory;

    /**
     * The central connection from tenancy config — resolves to the shared
     * central DB (mysql/mariadb in production, sqlite in tests).
     */
    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }

    protected $fillable = [
        'tenant_id',
        'app_module_id',
        'company_id',
        'status',
    ];

    protected $casts = [
        'app_module_id' => 'integer',
        'company_id' => 'integer',
    ];

    public function module(): BelongsTo
    {
        return $this->belongsTo(AppModule::class, 'app_module_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
