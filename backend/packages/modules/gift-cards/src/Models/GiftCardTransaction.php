<?php

declare(strict_types=1);

namespace Ibiz\Modules\GiftCards\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only gift-card movement: `issue`/`reload` raise the balance,
 * `redeem`/`expire` lower it. `amount_minor` is the absolute movement size and
 * `balance_after_minor` the card balance after it. Rows are never mutated.
 */
class GiftCardTransaction extends Model
{
    use CompanyScoped;

    public const TYPE_ISSUE = 'issue';

    public const TYPE_RELOAD = 'reload';

    public const TYPE_REDEEM = 'redeem';

    public const TYPE_EXPIRE = 'expire';

    protected $fillable = [
        'gift_card_id',
        'type',
        'amount_minor',
        'balance_after_minor',
        'reference',
        'narration',
    ];

    protected $casts = [
        'gift_card_id' => 'integer',
        'amount_minor' => 'integer',
        'balance_after_minor' => 'integer',
    ];

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class, 'gift_card_id');
    }
}
