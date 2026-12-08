<?php

declare(strict_types=1);

namespace Ibiz\Modules\GiftCards\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A serialized gift card or store-credit account. `balance_minor` is a
 * server-maintained projection of the append-only {@see GiftCardTransaction}
 * ledger — it is never client-writable. `party_profile_id` is a soft reference
 * (no cross-module FK).
 */
class GiftCard extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const TYPE_GIFT_CARD = 'gift_card';

    public const TYPE_STORE_CREDIT = 'store_credit';

    protected $fillable = [
        'card_no',
        'party_profile_id',
        'type',
        'balance_minor',
        'expires_on',
        'is_active',
        'note',
    ];

    protected $attributes = [
        'type' => self::TYPE_GIFT_CARD,
        'balance_minor' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'party_profile_id' => 'integer',
        'balance_minor' => 'integer',
        'expires_on' => 'date',
        'is_active' => 'boolean',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(GiftCardTransaction::class, 'gift_card_id');
    }

    /**
     * A card is expired when it carries an expiry date that is before today.
     */
    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->isBefore(now()->startOfDay());
    }
}
