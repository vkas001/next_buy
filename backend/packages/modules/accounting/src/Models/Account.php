<?php

namespace Ibiz\Modules\Accounting\Models;

use App\Traits\TenantScoped;
use Database\Factories\Tenant\Accounting\AccountFactory;
use Ibiz\Modules\Accounting\Models\Voucher\TdsEntry;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherDetail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Account extends Model
{
    use HasFactory;

    /** @use HasFactory<AccountFactory> */
    use TenantScoped;

    /**
     * `accounts` is tenant-shared and lives in the tenant database. Pinning
     * the connection here (mirroring User) keeps cross-connection eager loads
     * correct — eager loading through a company-connection CompanyAccount
     * would otherwise inherit the company connection and query a
     * non-existent `accounts` table.
     */
    public function getConnectionName()
    {
        return tenancy()->initialized ? 'tenant' : null;
    }

    protected $fillable = [
        'name',
        'code',
        'alias',
        'account_group_id',
        'address_line_1',
        'address_line_2',
        'tax_number',
        'phone_number',
        'email',
        'website',
        'fax',
        'contact_person_name',
        'contact_person_number',
        'tin_number',
        'is_active',
        'default_balance_type',
        'notes',
        'print_name',
        'is_system',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_system' => 'boolean',
    ];

    /**
     * Account belongs to an account group (nullable)
     */
    public function accountGroup(): BelongsTo
    {
        return $this->belongsTo(AccountGroup::class);
    }

    /**
     * Account may have a bank account record
     */
    public function bankAccounts(): MorphMany
    {
        return $this->morphMany(BankAccount::class, 'bankable');
    }

    public function tdsEntries(): HasMany
    {
        return $this->hasMany(TdsEntry::class, 'party_id');
    }

    public function voucherDetails(): HasMany
    {
        return $this->hasMany(VoucherDetail::class);
    }

    public function companyAccounts(): HasMany
    {
        return $this->hasMany(CompanyAccount::class);
    }

    public function balances(): HasManyThrough
    {
        return $this->hasManyThrough(
            AccountBalance::class,
            CompanyAccount::class,
            'account_id',
            'company_account_id',
            'id',
            'id'
        );
    }

    /**
     * Scope for active accounts
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
