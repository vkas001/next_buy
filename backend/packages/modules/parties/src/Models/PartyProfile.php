<?php

namespace Ibiz\Modules\Parties\Models;

use App\Support\Modules\ModuleEvents;
use App\Traits\CompanyScoped;
use Ibiz\Contracts\Events\PartyCreated;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer/supplier is linked to the tenant-shared chart of accounts through
 * the per-company bridge: `company_account_id` → `company_accounts`. There is no
 * `company_id`/`branch_id` column — isolation is by company database.
 */
class PartyProfile extends Model
{
    use CompanyScoped;
    use HasFactory;

    protected static function booted(): void
    {
        static::created(function (self $model): void {
            $companyId = ModuleEvents::activeCompanyId();
            if ($companyId === null) {
                return;
            }
            ModuleEvents::dispatch(new PartyCreated(
                partyId: (int) $model->getKey(),
                companyId: $companyId,
                partyType: $model->party_type ?? self::resolvePartyType($model),
                data: [
                    'company_account_id' => $model->company_account_id,
                    'account_id' => $model->companyAccount?->account_id,
                    'is_customer' => $model->is_customer,
                    'is_supplier' => $model->is_supplier,
                    'pan' => $model->pan,
                ],
            ));
        });
    }

    /**
     * Derive a party type from the customer/supplier flags when party_type
     * is not set explicitly.
     */
    protected static function resolvePartyType(self $model): string
    {
        if ($model->is_customer && $model->is_supplier) {
            return 'both';
        }

        if ($model->is_customer) {
            return 'customer';
        }

        if ($model->is_supplier) {
            return 'supplier';
        }

        return 'lead';
    }

    protected $fillable = [
        'company_account_id',
        'party_type',
        'is_customer',
        'is_supplier',
        'pan',
        'vat_number',
        'registration_number',
        'billing_address',
        'shipping_address',
        'contact_person',
        'mobile',
        'credit_limit',
        'credit_days',
        'opening_due',
        'price_level',
        'attributes',
        'tax_exempt',
        'is_active',
    ];

    protected $casts = [
        'is_customer' => 'boolean',
        'is_supplier' => 'boolean',
        'credit_limit' => 'integer',
        'credit_days' => 'integer',
        'opening_due' => 'integer',
        'attributes' => 'array',
        'tax_exempt' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'display_name',
        'account_name',
        'account_code',
    ];

    /**
     * The per-company account bridge that this party is attached to.
     */
    public function companyAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyAccount::class, 'company_account_id');
    }

    /**
     * The tenant-shared ledger account behind the bridge (read-only view).
     */
    public function getAccountAttribute(): ?Account
    {
        return $this->companyAccount?->account;
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->account?->print_name
            ?: $this->account?->name
            ?: $this->account?->alias
            ?: $this->contact_person
            ?: "Party #{$this->id}";
    }

    public function getAccountNameAttribute(): ?string
    {
        return $this->account?->name;
    }

    public function getAccountCodeAttribute(): ?string
    {
        return $this->account?->code;
    }
}
