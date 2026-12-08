<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Integrations\Enums\DeviceMode;
use Ibiz\Modules\Integrations\Enums\DeviceStatus;
use Ibiz\Modules\Integrations\Services\IntegrationDeviceModelCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A pre-registered attendance device, bound to exactly one company.
 */
class IntegrationDevice extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $fillable = [
        'definition_key',
        'name',
        'branch_id',
        'external_id',
        'serial_number',
        'device_model_key',
        'mode',
        'status',
        'timezone',
        'config',
        'secret_encrypted',
        'key_prefix',
        'last_seen_at',
        'last_sync_at',
        'firmware',
        'metadata',
        'created_by',
    ];

    /** Never serialize secret material. */
    protected $hidden = [
        'secret_encrypted',
    ];

    protected $casts = [
        'config' => 'array',
        'metadata' => 'array',
        'mode' => DeviceMode::class,
        'status' => DeviceStatus::class,
        'secret_encrypted' => 'encrypted',
        'last_seen_at' => 'datetime',
        'last_sync_at' => 'datetime',
    ];

    /**
     * The catalog model this device is registered as (central connection), or
     * null when the device has no model selected.
     */
    public function catalogModel(): ?IntegrationDeviceModel
    {
        return app(IntegrationDeviceModelCatalog::class)
            ->find($this->definition_key, $this->device_model_key);
    }
}
