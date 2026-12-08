<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A loyalty account for a customer (party). `party_profile_id` is a soft
 * reference (no cross-module FK). `lifetime_points` / `current_points` are
 * server-maintained projections of the append-only {@see LoyaltyEntry} ledger —
 * they are never client-writable.
 */
class LoyaltyAccount extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'party_profile_id',
        'account_no',
        'name',
        'tier',
        'lifetime_points',
        'current_points',
        'is_active',
    ];

    protected $attributes = [
        'tier' => 'bronze',
        'lifetime_points' => 0,
        'current_points' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'party_profile_id' => 'integer',
        'lifetime_points' => 'integer',
        'current_points' => 'integer',
        'is_active' => 'boolean',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(LoyaltyEntry::class, 'loyalty_account_id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(LoyaltyRedemption::class, 'loyalty_account_id');
    }
}
