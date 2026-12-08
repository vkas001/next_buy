<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item on a count sheet. Expected is snapshotted at count time; counted is
 * entered on the floor; variance drives the adjustment movement on approval.
 */
class StockCountLine extends Model
{
    use CompanyScoped;

    protected $table = 'wh_stock_count_lines';

    protected $fillable = [
        'stock_count_id',
        'item_id',
        'item_variant_id',
        'item_unit_id',
        'location_id',
        'expected_quantity',
        'counted_quantity',
        'variance_quantity',
        'unit_cost',
        'reason_id',
        'stock_transaction_id',
        'notes',
        'counted_at',
    ];

    protected $casts = [
        'stock_count_id' => 'integer',
        'item_id' => 'integer',
        'item_variant_id' => 'integer',
        'item_unit_id' => 'integer',
        'location_id' => 'integer',
        'expected_quantity' => 'decimal:3',
        'counted_quantity' => 'decimal:3',
        'variance_quantity' => 'decimal:3',
        'unit_cost' => 'integer',
        'reason_id' => 'integer',
        'stock_transaction_id' => 'integer',
        'counted_at' => 'datetime',
    ];

    public function count(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    public function reason(): BelongsTo
    {
        return $this->belongsTo(ShrinkageReason::class, 'reason_id');
    }
}
