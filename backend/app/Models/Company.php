<?php

namespace App\Models;

use App\Models\Tenant\CompanyCategory;
use App\Models\Tenant\Foundation\Attribute;
use App\Traits\HasTenantMedia;
use Database\Factories\CompanyFactory;
use Ibiz\Modules\Accounting\Models\AccountGroup;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Accounting\Models\Voucher\TdsEntry;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType as MasterVoucherType;
use Ibiz\Modules\Billing\Models\BillSundry;
use Ibiz\Modules\Billing\Models\DiscountStructure;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction as MasterStockTransaction;
use Ibiz\Modules\Inventory\Models\Stock\StockTransfer;
use Ibiz\Modules\Masters\Models\CompanyCurrencySetting;
use Ibiz\Modules\Masters\Models\CurrencySetting;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Ibiz\Modules\Purchase\Models\PurchaseType;
use Ibiz\Modules\Setup\Models\Branch;
use Ibiz\Modules\Setup\Models\TaxSetting;
use Ibiz\Modules\Tax\Models\TaxReturnPeriod;
use Ibiz\Modules\Tax\Models\TdsCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\MediaLibrary\HasMedia;

class Company extends Model implements HasMedia
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, HasTenantMedia;

    protected $fillable = [
        'name',
        'alias',
        'print_name',
        'short_name',
        'date_type',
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
        'tax_number',
        'tin',
        'category',
        'is_active',
        'tracking',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'tracking' => 'array',
    ];

    public function attributes()
    {
        return $this->morphMany(Attribute::class, 'attributable');
    }

    /**
     * Company has many branches
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /**
     * Company has many fiscal years
     */
    public function fiscalYears(): HasMany
    {
        return $this->hasMany(FiscalYear::class);
    }

    /**
     * Company has many company-account pivot records.
     */
    public function companyAccounts(): HasMany
    {
        return $this->hasMany(CompanyAccount::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(MasterStockTransaction::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function currencySetting(): HasOne
    {
        return $this->hasOne(CurrencySetting::class);
    }

    public function companyCurrencySetting(): HasOne
    {
        return $this->hasOne(CompanyCurrencySetting::class);
    }

    public function taxSetting(): HasOne
    {
        return $this->hasOne(TaxSetting::class);
    }

    public function purchaseTypes(): HasMany
    {
        return $this->hasMany(PurchaseType::class);
    }

    public function billSundries(): HasMany
    {
        return $this->hasMany(BillSundry::class);
    }

    public function taxReturnPeriods(): HasMany
    {
        return $this->hasMany(TaxReturnPeriod::class);
    }

    public function tdsCategories(): HasMany
    {
        return $this->hasMany(TdsCategory::class);
    }

    public function tdsEntries(): HasMany
    {
        return $this->hasMany(TdsEntry::class);
    }

    public function stockTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class);
    }

    // -------------------------------------------------------------------------
    // Missing relationships (verified: company_id exists in each table)
    // -------------------------------------------------------------------------

    /**
     * Company has many account groups.
     *
     * Confirmed: company_id added to account_groups via
     * 2026_04_29_000800_alter_tenant_foundation_tables.php
     */
    public function accountGroups(): HasMany
    {
        return $this->hasMany(AccountGroup::class);
    }

    /**
     * Company has many voucher types.
     *
     * Confirmed: company_id added to voucher_types via
     * 2026_04_29_000800_alter_tenant_foundation_tables.php
     */
    public function voucherTypes(): HasMany
    {
        return $this->hasMany(MasterVoucherType::class);
    }

    /**
     * Company has many discount structures.
     *
     * Confirmed: company_id present in discount_structures fillable and
     * added via 2026_04_23_000440_alter_discount_structures_table_add_business_fields.php
     */
    public function discountStructures(): HasMany
    {
        return $this->hasMany(DiscountStructure::class);
    }

    /**
     * Company has many tax categories.
     *
     * Confirmed: company_id present in tax_categories fillable and
     * added via 2026_04_29_000800_alter_tenant_foundation_tables.php
     */
    public function taxCategories(): HasMany
    {
        return $this->hasMany(TaxCategory::class);
    }

    /**
     * The industry category definition this company belongs to (by key).
     */
    public function companyCategory()
    {
        return $this->belongsTo(CompanyCategory::class, 'category', 'key');
    }

    public function registerMediaCollections(): void
    {

        $this->addMediaCollection('logo')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/svg+xml', 'image/webp']);

        $this->addMediaCollection('cover')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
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

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    /**
     * Scope a query to only include active companies.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to only include inactive companies.
     */
    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }

    /**
     * Scope a query to search companies by name, alias, short_name, or tax_number.
     * Accepts a nullable search string; returns unmodified query if blank.
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! $search || trim($search) === '') {
            return $query;
        }

        $term = '%'.trim($search).'%';

        return $query->where(function (Builder $q) use ($term): void {
            $q->where('name', 'LIKE', $term)
                ->orWhere('alias', 'LIKE', $term)
                ->orWhere('short_name', 'LIKE', $term)
                ->orWhere('tax_number', 'LIKE', $term);
        });
    }

    public function getEffectiveCurrencyCodeAttribute(): string
    {
        $setting = $this->relationLoaded('companyCurrencySetting')
            ? $this->companyCurrencySetting
            : $this->companyCurrencySetting()->with('baseCurrency:id,code')->first();

        if ($setting && ! $setting->relationLoaded('baseCurrency')) {
            $setting->load('baseCurrency:id,code');
        }

        $code = $setting?->baseCurrency?->code;
        if ($code) {
            return (string) $code;
        }

        return (string) ($this->currency ?? 'NPR');
    }
}
