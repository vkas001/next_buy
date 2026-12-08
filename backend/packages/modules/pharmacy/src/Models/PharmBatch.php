<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A batch of a drug held on hand, keyed (drug_id, batch_no). `quantity_on_hand`
 * starts equal to `quantity_received` and is decremented by FEFO dispensing
 * (earliest `expiry_date` first) and restored by a return.
 */
class PharmBatch extends Model
{
    use CompanyScoped;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_DEPLETED = 'depleted';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_EXPIRED,
        self::STATUS_DEPLETED,
    ];

    protected $fillable = [
        'drug_id',
        'batch_no',
        'expiry_date',
        'quantity_received',
        'quantity_on_hand',
        'cost_minor',
        'mrp_minor',
        'status',
    ];

    protected $casts = [
        'drug_id' => 'integer',
        'expiry_date' => 'date:Y-m-d',
        'quantity_received' => 'decimal:3',
        'quantity_on_hand' => 'decimal:3',
        'cost_minor' => 'integer',
        'mrp_minor' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $batch): void {
            if ($batch->quantity_on_hand === null) {
                $batch->quantity_on_hand = $batch->quantity_received ?? 0;
            }
        });
    }

    public function drug(): BelongsTo
    {
        return $this->belongsTo(PharmDrug::class, 'drug_id');
    }

    /**
     * Batches eligible for FEFO allocation: active and with stock remaining.
     *
     * @param  Builder<PharmBatch>  $query
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_ACTIVE)
            ->where('quantity_on_hand', '>', 0);
    }
}
