<?php

namespace Ibiz\Modules\Accounting\Models;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Company\CompanyAccountFactory;
use Ibiz\Modules\Parties\Models\PartyProfile;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CompanyAccount extends Model
{
    /** @use HasFactory<CompanyAccountFactory> */
    use CompanyScoped;

    use HasFactory;

    protected $fillable = [
        'account_id',
        'code',
        'alias',
        'is_active',
        'notes',

    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function account()
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    /**
     * Fiscal-year and branch scoped balances for this company-account bridge.
     */
    public function balances(): HasMany
    {
        return $this->hasMany(AccountBalance::class, 'company_account_id')
            ->orderBy('fiscal_year_id');
    }

    /**
     * The customer/supplier profile attached to this bridge (one-to-one).
     */
    public function partyProfile(): HasOne
    {
        return $this->hasOne(PartyProfile::class, 'company_account_id');
    }
}
