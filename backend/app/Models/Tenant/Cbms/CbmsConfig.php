<?php

namespace App\Models\Tenant\Cbms;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class CbmsConfig extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'username',
        'password',
        'seller_pan',
        'environment',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $hidden = [
        'password',
    ];
}
