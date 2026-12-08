<?php

namespace Ibiz\Modules\Sales\Models;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Voucher\Voucher;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Ibiz\Modules\Masters\Support\StampsMoneyPrecision;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class SalesPayment extends Model
{
    use CompanyScoped, HasFactory, StampsMoneyPrecision;

    const STATUS_PENDING = 'pending';

    const STATUS_AUTHORIZED = 'authorized';

    const STATUS_COMPLETED = 'completed';

    const STATUS_CAPTURED = 'captured';

    const STATUS_SETTLED = 'settled';

    const STATUS_CLEARED = 'cleared';

    const STATUS_DECLINED = 'declined';

    const STATUS_FAILED = 'failed';

    const STATUS_CANCELLED = 'cancelled';

    const STATUS_VOIDED = 'voided';

    const STATUS_EXPIRED = 'expired';

    const STATUS_REFUNDED = 'refunded';

    const STATUS_PARTIALLY_REFUNDED = 'partially_refunded';

    const STATUSES_THAT_COUNT_AS_PAID = [
        self::STATUS_COMPLETED,
        self::STATUS_CAPTURED,
        self::STATUS_SETTLED,
        self::STATUS_CLEARED,
        self::STATUS_PARTIALLY_REFUNDED,
    ];

    protected $fillable = [
        'sales_document_id',
        'payment_method_id',
        'fiscal_year_id',
        'payment_number',
        'payment_date',
        'payment_type',
        'amount',
        'tender_amount',
        'change_due',
        'payment_status',
        'captured_amount',
        'refunded_amount',
        'failure_reason',
        'processed_at',
        'reference_number',
        'card_type',
        'bank_name',
        'expected_clearance_date',
        'cleared_date',
        'pos_transaction_id',
        'card_swipe_data',
        'created_by_user_id',
        'notes',
        'currency_id',
        'currency_code',
        'amount_factor',
        'calculation_scale',
        'posting_scale',
        'rounding_method',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'expected_clearance_date' => 'date',
        'cleared_date' => 'date',
        'amount' => 'integer',
        'tender_amount' => 'integer',
        'change_due' => 'integer',
        'captured_amount' => 'integer',
        'refunded_amount' => 'integer',
        'currency_id' => 'integer',
        'amount_factor' => 'integer',
        'calculation_scale' => 'integer',
        'posting_scale' => 'integer',
        'processed_at' => 'datetime',
    ];

    public function isSuccessful(): bool
    {
        return in_array($this->payment_status, self::STATUSES_THAT_COUNT_AS_PAID, true);
    }

    public function netPaidAmount(): int
    {
        if (! $this->isSuccessful()) {
            return 0;
        }

        $captured = (int) ($this->captured_amount ?? $this->amount ?? 0);
        $refunded = (int) ($this->refunded_amount ?? 0);
        $change = (int) ($this->change_due ?? 0);

        return max($captured - $refunded - $change, 0);
    }

    public static function successfulStatuses(): array
    {
        return self::STATUSES_THAT_COUNT_AS_PAID;
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class, 'fiscal_year_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function receiptVoucher(): MorphOne
    {
        return $this->morphOne(Voucher::class, 'source');
    }

    public function resolveReceiptVoucher(): ?Voucher
    {
        $direct = $this->receiptVoucher()
            ->whereHas('voucherType', fn ($q) => $q->whereIn('code', ['RV', 'REC']))
            ->first();

        if ($direct) {
            return $direct;
        }

        return Voucher::withoutGlobalScope('tenant_filter')
            ->where('source_type', SalesDocument::class)
            ->where('source_id', $this->sales_document_id)
            ->whereHas('voucherType', fn ($q) => $q->whereIn('code', ['RV', 'REC']))
            ->where('reference', $this->payment_number)
            ->first();
    }
}
