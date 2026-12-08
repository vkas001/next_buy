<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A device model in a provider's catalog (the selectable "model" in the device
 * form). Lives in the CENTRAL database; seeded by provider modules and read by
 * every company. Some provider APIs are model/version specific, so `capabilities`,
 * `push_versions` and `auth_modes` narrow what a given model supports.
 */
class IntegrationDeviceModel extends Model
{
    protected $fillable = [
        'definition_key',
        'key',
        'name',
        'series',
        'capabilities',
        'push_versions',
        'auth_modes',
        'config_schema',
        'default_config',
        'notes',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'capabilities' => 'array',
        'push_versions' => 'array',
        'auth_modes' => 'array',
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
