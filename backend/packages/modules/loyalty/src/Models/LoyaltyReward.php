<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A redeemable reward: a points cost and the monetary value (integer minor
 * units) granted as a discount when redeemed.
 */
class LoyaltyReward extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'points_cost',
        'discount_minor',
        'is_active',
    ];

    protected $attributes = [
        'points_cost' => 0,
        'discount_minor' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'points_cost' => 'integer',
        'discount_minor' => 'integer',
        'is_active' => 'boolean',
    ];
}
