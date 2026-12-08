<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class NtfDeviceToken extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'user_id',
        'branch_id',
        'platform',
        'device_token',
        'device_name',
        'last_seen_at',
        'is_active',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'branch_id' => 'integer',
        'last_seen_at' => 'datetime',
        'is_active' => 'boolean',
    ];
}
