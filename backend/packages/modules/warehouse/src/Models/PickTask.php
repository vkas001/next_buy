<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A picklist line. Picking does not move stock — the quantity leaves the ledger
 * through StockMovementService when the source document posts; this records the
 * floor work against the reservation.
 */
class PickTask extends Model
{
    use CompanyScoped;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PICKED = 'picked';

    public const STATUS_SHORT = 'short';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PICKED,
        self::STATUS_SHORT,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'wh_pick_tasks';

    protected $fillable = [
        'pick_wave_id',
        'item_id',
        'item_variant_id',
        'item_unit_id',
        'from_location_id',
        'stock_reservation_id',
        'quantity',
        'picked_quantity',
        'reference_type',
        'reference_id',
        'status',
        'created_by',
        'picked_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'picked_quantity' => 0,
    ];

    protected $casts = [
        'pick_wave_id' => 'integer',
        'item_id' => 'integer',
        'item_variant_id' => 'integer',
        'item_unit_id' => 'integer',
        'from_location_id' => 'integer',
        'stock_reservation_id' => 'integer',
        'quantity' => 'decimal:3',
        'picked_quantity' => 'decimal:3',
        'reference_id' => 'integer',
        'created_by' => 'integer',
        'picked_at' => 'datetime',
    ];

    public function wave(): BelongsTo
    {
        return $this->belongsTo(PickWave::class, 'pick_wave_id');
    }
}
