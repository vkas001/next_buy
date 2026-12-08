<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PaymentIntent extends Model
{
    use CompanyScoped, SoftDeletes;

    const STATUS_INITIATED = 'initiated';

    const STATUS_AUTHORIZED = 'authorized';

    const STATUS_CAPTURED = 'captured';

    const STATUS_VOIDED = 'voided';

    const STATUS_FAILED = 'failed';

    const STATUS_CANCELLED = 'cancelled';

    const STATUS_SETTLED = 'settled';

    const STATUS_REFUNDED = 'refunded';

    const STATUS_PARTIALLY_REFUNDED = 'partially_refunded';

    const STATUS_EXPIRED = 'expired';

    const STATUSES_THAT_COUNT_AS_PAID = [
        self::STATUS_CAPTURED,
        self::STATUS_SETTLED,
        self::STATUS_PARTIALLY_REFUNDED,
    ];

    protected $fillable = [
        'scope',
        'company_id',
        'tenant_id',
        'branch_id',
        'fiscal_year_id',
        'payable_type',
        'payable_id',
        'payable_purpose',
        'gateway',
        'gateway_definition_key',
        'gateway_intent_id',
        'gateway_reference',
        'gateway_transaction_id',
        'amount',
        'captured_amount',
        'refunded_amount',
        'currency',
        'status',
        'failure_reason',
        'idempotency_key',
        'callback_response',
        'verified_at',
        'created_by_user_id',
    ];

    protected $casts = [
        'amount' => 'integer',
        'captured_amount' => 'integer',
        'refunded_amount' => 'integer',
        'callback_response' => 'array',
        'verified_at' => 'datetime',
    ];

    public function isSuccessful(): bool
    {
        return in_array($this->status, self::STATUSES_THAT_COUNT_AS_PAID, true);
    }

    public function isFinal(): bool
    {
        return in_array($this->status, [
            self::STATUS_CAPTURED,
            self::STATUS_VOIDED,
            self::STATUS_FAILED,
            self::STATUS_CANCELLED,
            self::STATUS_SETTLED,
            self::STATUS_REFUNDED,
            self::STATUS_EXPIRED,
        ], true);
    }

    public function markCaptured(?string $gatewayTransactionId, ?array $callbackResponse = null): void
    {
        $this->update([
            'status' => self::STATUS_CAPTURED,
            'captured_amount' => $this->amount,
            'gateway_transaction_id' => $gatewayTransactionId,
            'callback_response' => $callbackResponse,
            'verified_at' => now(),
        ]);
    }

    public function markFailed(string $reason, ?array $callbackResponse = null): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'failure_reason' => $reason,
            'callback_response' => $callbackResponse,
        ]);
    }
}
