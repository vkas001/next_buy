<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Per-provider credentials (encrypted), company-scoped. Never serialized.
 */
class IntegrationCredential extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'definition_key',
        'name',
        'credentials_encrypted',
        'is_active',
        'last_verified_at',
    ];

    protected $hidden = [
        'credentials_encrypted',
    ];

    protected $casts = [
        'credentials_encrypted' => 'encrypted:array',
        'is_active' => 'boolean',
        'last_verified_at' => 'datetime',
    ];
}
