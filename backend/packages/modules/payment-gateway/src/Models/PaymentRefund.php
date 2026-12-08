<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class PaymentRefund extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'payment_intent_id',
        'company_id',
        'gateway_definition_key',
        'gateway_reference',
        'gateway_refund_id',
        'amount',
        'reason',
        'status',
        'failure_reason',
        'gateway_response',
        'created_by_user_id',
    ];

    protected $casts = [
        'amount' => 'integer',
        'gateway_response' => 'array',
    ];
}
