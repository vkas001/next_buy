<?php

declare(strict_types=1);

namespace Ibiz\Modules\Expenses\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An employee expense reimbursement claim. `amount_minor` is the server-computed
 * sum of the claim lines (integer minor units). `employee_id`/`approved_by` are
 * soft references — no cross-module FK.
 */
class ExpClaim extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_PAID = 'paid';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_PAID,
    ];

    protected $fillable = [
        'employee_id',
        'approved_by',
        'claim_no',
        'category',
        'notes',
        'receipts',
        'amount_minor',
        'status',
        'submitted_at',
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'paid_at',
        'voucher_id',
        'payout_voucher_id',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'approved_by' => 'integer',
        'receipts' => 'array',
        'amount_minor' => 'integer',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'paid_at' => 'datetime',
        'voucher_id' => 'integer',
        'payout_voucher_id' => 'integer',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(ExpClaimLine::class, 'exp_claim_id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isSubmitted(): bool
    {
        return $this->status === self::STATUS_SUBMITTED;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }
}
