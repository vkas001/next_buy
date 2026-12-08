<?php

namespace Ibiz\Modules\Masters\Models;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Company\FiscalYearFactory;
use Ibiz\Modules\Accounting\Models\AccountBalance as MastersAccountBalance;
use Ibiz\Modules\Accounting\Models\Voucher\TdsEntry;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction as MasterStockTransaction;
use Ibiz\Modules\Inventory\Models\Stock\StockTransfer;
use Ibiz\Modules\Tax\Models\TaxReturnPeriod;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fiscal year (masters module).
 *
 * Owned by masters because it is a shared reference dimension: document number
 * sequences, account balances, vouchers, stock and tax returns all scope to it.
 */
class FiscalYear extends Model
{
    /** @use HasFactory<FiscalYearFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'rank',
        'name',
        'code',
        'start_date',
        'end_date',
        'is_current',
        'allow_entry',
        'is_active',
        'is_closed',
        'closed_at',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_current' => 'boolean',
        'allow_entry' => 'boolean',
        'is_active' => 'boolean',
        'is_closed' => 'boolean',
        'closed_at' => 'datetime',
    ];

    /**
     * Fiscal year has many account balances
     */
    public function accountBalances(): HasMany
    {
        return $this->hasMany(MastersAccountBalance::class);
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(MasterStockTransaction::class);
    }

    public function taxReturnPeriods(): HasMany
    {
        return $this->hasMany(TaxReturnPeriod::class);
    }

    public function tdsEntries(): HasMany
    {
        return $this->hasMany(TdsEntry::class);
    }

    public function stockTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class);
    }

    public function documentNumberSequences(): HasMany
    {
        return $this->hasMany(DocumentNumberSequence::class);
    }

    /**
     * Scope for current fiscal year
     */
    public function scopeCurrent($query)
    {
        return $query->where('is_current', true);
    }

    /**
     * Scope for fiscal years allowing entry
     */
    public function scopeAllowEntry($query)
    {
        return $query->where('allow_entry', true);
    }

    public function scopeOpen($query)
    {
        return $query->where('is_closed', false);
    }
}
