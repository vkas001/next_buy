<?php

namespace Ibiz\Modules\Setup\Models;

use App\Models\Tenant\Foundation\Attribute;
use App\Models\Tenant\Terminal\Terminal;
use App\Models\User;
use App\Traits\CompanyScoped;
use App\Traits\HasTenantMedia;
use Database\Factories\Tenant\Company\BranchFactory;
use Ibiz\Modules\Accounting\Models\AccountBalance as MastersAccountBalance;
use Ibiz\Modules\Accounting\Models\Voucher\TdsEntry;
use Ibiz\Modules\Billing\Models\BillSundry;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction as MasterStockTransaction;
use Ibiz\Modules\Inventory\Models\Stock\StockTransfer;
use Ibiz\Modules\Masters\Models\DocumentNumberSequence;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Tax\Models\LocalTax;
use Ibiz\Modules\Tax\Models\TaxReturnPeriod;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;

class Branch extends Model implements HasMedia
{
    /** @use HasFactory<BranchFactory> */
    use CompanyScoped, HasFactory, HasTenantMedia;

    protected $fillable = [
        'name',
        'code',
        'country',
        'state',
        'city',
        'address_line_1',
        'address_line_2',
        'pincode',
        'phone_number',
        'email',
        'fax',
        'website',
        'is_active',
        'is_main',
        'is_warehouse',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_main' => 'boolean',
        'is_warehouse' => 'boolean',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('logo')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml']);
    }

    public function registerMediaConversions($media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(200)
            ->height(200)
            ->sharpen(10)
            ->performOnCollections('logo', 'cover');

        $this->addMediaConversion('preview')
            ->width(800)
            ->height(400)
            ->performOnCollections('cover');
    }

    /**
     * Branch has many fiscal years
     */
    public function fiscalYears(): HasMany
    {
        return $this->hasMany(FiscalYear::class);
    }

    /**
     * Branch has many account balances
     */
    public function accountBalances(): HasMany
    {
        return $this->hasMany(MastersAccountBalance::class);
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(MasterStockTransaction::class);
    }

    public function localTaxes(): HasMany
    {
        return $this->hasMany(LocalTax::class);
    }

    public function terminals(): HasMany
    {
        return $this->hasMany(Terminal::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function billSundries(): HasMany
    {
        return $this->hasMany(BillSundry::class);
    }

    public function documentNumberSequences(): HasMany
    {
        return $this->hasMany(DocumentNumberSequence::class);
    }

    public function taxReturnPeriods(): HasMany
    {
        return $this->hasMany(TaxReturnPeriod::class);
    }

    public function tdsEntries(): HasMany
    {
        return $this->hasMany(TdsEntry::class);
    }

    public function fromStockTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'from_branch_id');
    }

    public function toStockTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'to_branch_id');
    }

    public function attributes()
    {
        return $this->morphMany(Attribute::class, 'attributable');
    }

    /**
     * Scope for active branches
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeWarehouses($query)
    {
        return $query->where('is_warehouse', true);
    }
}
