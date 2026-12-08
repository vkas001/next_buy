<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstalledAppModule extends Model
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
        'status',
        'version',
        'installed_at',
    ];

    protected $casts = [
        'installed_at' => 'datetime',
    ];

    /**
     * The module definition this install row references.
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(AppModule::class, 'app_module_id');
    }

    /**
     * The tenant that installed this module.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
