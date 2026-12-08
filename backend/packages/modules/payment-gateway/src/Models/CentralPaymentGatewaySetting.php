<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Models;

use Illuminate\Database\Eloquent\Model;

class CentralPaymentGatewaySetting extends Model
{
    protected $fillable = [
        'gateway_definition_key',
        'encrypted_credentials',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }
}
