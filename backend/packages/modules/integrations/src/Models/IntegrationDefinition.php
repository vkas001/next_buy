<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A provider definition (the selectable "brand/type"). Lives in the CENTRAL
 * database; seeded by provider modules and read by every company.
 */
class IntegrationDefinition extends Model
{
    protected $fillable = [
        'key',
        'display_name',
        'family',
        'protocol',
        'vendor',
        'capabilities',
        'auth_type',
        'config_schema',
        'default_config',
        'version',
        'min_kernel_version',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'capabilities' => 'array',
        'config_schema' => 'array',
        'default_config' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }
}
