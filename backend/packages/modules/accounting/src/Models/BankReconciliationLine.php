<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherDetail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single bank statement line. `amount_minor` is signed: positive = money into
 * the account (matches a ledger debit), negative = money out (matches a credit).
 */
class BankReconciliationLine extends Model
{
    use CompanyScoped;

    public const MATCH_AUTO = 'auto';

    public const MATCH_MANUAL = 'manual';

    protected $table = 'bank_reconciliation_lines';

    protected $fillable = [
        'bank_reconciliation_id',
        'statement_date',
        'description',
        'reference',
        'amount_minor',
        'company_account_id',
        'voucher_detail_id',
        'match_type',
        'matched_at',
    ];

    protected $casts = [
        'bank_reconciliation_id' => 'integer',
        'statement_date' => 'date',
        'amount_minor' => 'integer',
        'company_account_id' => 'integer',
        'voucher_detail_id' => 'integer',
        'matched_at' => 'datetime',
    ];

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(BankReconciliation::class, 'bank_reconciliation_id');
    }

    public function voucherDetail(): BelongsTo
    {
        return $this->belongsTo(VoucherDetail::class, 'voucher_detail_id');
    }

    public function isMatched(): bool
    {
        return $this->voucher_detail_id !== null;
    }
}
