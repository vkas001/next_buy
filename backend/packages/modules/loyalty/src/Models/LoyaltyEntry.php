<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * An append-only entry in the points ledger. A row records a signed `points`
 * delta and the running `points_after`; it is never updated or deleted — a
 * correction is a new compensating entry.
 */
class LoyaltyEntry extends Model
{
    use CompanyScoped;

    public const TYPE_ACCRUAL = 'accrual';

    public const TYPE_REDEMPTION = 'redemption';

    public const TYPE_ADJUSTMENT = 'adjustment';

    /** The ledger is created-only: no `updated_at` column. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'loyalty_account_id',
        'type',
        'points',
        'points_after',
        'source_type',
        'source_id',
        'narration',
    ];

    protected $casts = [
        'loyalty_account_id' => 'integer',
        'points' => 'integer',
        'points_after' => 'integer',
        'source_id' => 'integer',
        'created_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    /**
     * Enforce append-only at the model boundary: an existing row can never be
     * saved again.
     */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new RuntimeException('Loyalty entries are append-only and cannot be modified.');
        }

        return parent::save($options);
    }
}
