<?php

namespace Ibiz\Modules\Accounting\Models\Voucher;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Voucher\VoucherDetailFactory;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoucherDetail extends Model
{
    /** @use HasFactory<VoucherDetailFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'voucher_id',
        'line_no',
        'company_account_id',
        'account_id',
        'type',
        'amount',
        'reference_type',
        'reference_id',
        'cost_center_id',
        'tax_category_id',
        'item_id',
        'party_id',
        'tds_entry_id',
        'narration',
    ];

    protected $casts = [
        'amount' => 'integer',
        'line_no' => 'integer',
    ];

    /**
     * VoucherDetail belongs to a voucher
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /**
     * VoucherDetail belongs to an account
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'party_id');
    }

    public function tdsEntry(): BelongsTo
    {
        return $this->belongsTo(TdsEntry::class);
    }

    public function getBranchIdAttribute($value)
    {
        if ($value !== null) {
            return $value;
        }
        if (! $this->relationLoaded('voucher')) {
            return null;
        }

        return $this->voucher->branch_id ?? null;
    }

    public function getFiscalYearIdAttribute($value)
    {
        if ($value !== null) {
            return $value;
        }
        if (! $this->relationLoaded('voucher')) {
            return null;
        }

        return $this->voucher->fiscal_year_id ?? null;
    }
}
