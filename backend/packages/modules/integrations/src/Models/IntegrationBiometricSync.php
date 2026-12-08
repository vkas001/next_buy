<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class IntegrationBiometricSync extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'biometric_id',
        'device_id',
        'status',
        'attempts',
        'last_error',
        'synced_at',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'synced_at' => 'datetime',
    ];
}
