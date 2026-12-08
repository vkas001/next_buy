<?php

namespace Ibiz\Modules\Accounting\Models;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Accounting\AccountBalanceFactory;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountBalance extends Model
{
    /** @use HasFactory<AccountBalanceFactory> */
    use CompanyScoped;

    use HasFactory;

    protected static function booted(): void
    {
        static::deleting(function () {
            abort(409, 'Account balance records cannot be deleted. Use the close period feature instead.');
        });
    }

    protected $fillable = [
        'company_account_id',
        'fiscal_year_id',
        'branch_id',
        'opening_balance',
        'opening_balance_type',
        'previous_year_balance',
        'previous_year_balance_type',
        'is_closed',
        'closed_at',
    ];

    protected $casts = [
        'opening_balance' => 'integer',
        'previous_year_balance' => 'integer',
        'is_closed' => 'boolean',
        'closed_at' => 'datetime',
    ];

    public function companyAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyAccount::class, 'company_account_id');
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function getAccountAttribute()
    {
        return $this->companyAccount?->account;
    }
}
