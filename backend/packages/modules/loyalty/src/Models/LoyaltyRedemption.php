<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A points redemption. `sales_document_id` is a soft reference to the sale the
 * redemption was applied to; `voucher_id` points at the ledger voucher posted
 * through the accounting kernel.
 */
class LoyaltyRedemption extends Model
{
    use CompanyScoped;

    public const STATUS_POSTED = 'posted';

    protected $fillable = [
        'loyalty_account_id',
        'loyalty_reward_id',
        'points_spent',
        'discount_minor',
        'sales_document_id',
        'status',
        'voucher_id',
    ];

    protected $attributes = [
        'status' => self::STATUS_POSTED,
    ];

    protected $casts = [
        'loyalty_account_id' => 'integer',
        'loyalty_reward_id' => 'integer',
        'points_spent' => 'integer',
        'discount_minor' => 'integer',
        'sales_document_id' => 'integer',
        'voucher_id' => 'integer',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(LoyaltyReward::class, 'loyalty_reward_id');
    }
}
