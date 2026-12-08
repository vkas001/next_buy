<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Maps a device-local user reference to an HR employee (soft reference).
 */
class IntegrationDeviceUser extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'device_id',
        'employee_id',
        'subject_type',
        'subject_id',
        'user_id',
        'device_user_ref',
        'status',
        'synced_at',
    ];

    protected $casts = [
        'synced_at' => 'datetime',
        'subject_id' => 'integer',
        'employee_id' => 'integer',
    ];
}
