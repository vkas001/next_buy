<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OsPersonalizationSetting extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'auth_mode',
        'settings',
    ];

    protected $casts = [
        'settings' => 'array',
    ];

    public function getConnectionName()
    {
        return tenancy()->initialized ? 'tenant' : null;
    }
}
