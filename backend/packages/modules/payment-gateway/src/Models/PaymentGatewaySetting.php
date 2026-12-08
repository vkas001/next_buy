<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class PaymentGatewaySetting extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'gateway_definition_key',
        'encrypted_credentials',
        'is_active',
    ];

    /** Never echo encrypted credential payloads back over the API. */
    protected $hidden = [
        'encrypted_credentials',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
