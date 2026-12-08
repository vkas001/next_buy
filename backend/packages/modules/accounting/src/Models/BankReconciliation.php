<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bank reconciliation header: a statement period for one company-account
 * (cash/bank ledger bridge). Balances are integer minor units. Matching is
 * read-only over the existing journal — no ledger writes.
 */
class BankReconciliation extends Model
{
    use CompanyScoped;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
    ];

    protected $table = 'bank_reconciliations';

    protected $fillable = [
        'company_account_id',
        'bank_account_id',
        'statement_start_date',
        'statement_end_date',
        'opening_balance',
        'closing_balance',
        'status',
        'notes',
        'completed_by',
        'completed_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected $casts = [
        'company_account_id' => 'integer',
        'bank_account_id' => 'integer',
        'statement_start_date' => 'date',
        'statement_end_date' => 'date',
        'opening_balance' => 'integer',
        'closing_balance' => 'integer',
        'completed_by' => 'integer',
        'completed_at' => 'datetime',
    ];

    public function companyAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyAccount::class, 'company_account_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BankReconciliationLine::class, 'bank_reconciliation_id');
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }
}
