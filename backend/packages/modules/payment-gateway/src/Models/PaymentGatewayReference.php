<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentGatewayReference extends Model
{
    protected $fillable = [
        'gateway_definition_key',
        'gateway_reference',
        'scope',
        'tenant_id',
        'company_id',
        'intent_id',
        'intent_connection',
    ];

    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }
}
