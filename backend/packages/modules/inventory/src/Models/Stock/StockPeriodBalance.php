<?php

namespace Ibiz\Modules\Inventory\Models\Stock;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Stock\StockPeriodBalanceFactory;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockPeriodBalance extends Model
{
    /** @use HasFactory<StockPeriodBalanceFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'fiscal_year_id',
        'branch_id',
        'period',
        'item_id',
        'unit_id',
        'batch_id',
        'opening_quantity',
        'closing_quantity',
        'average_cost',
        'closing_average_cost',
        'total_value',
    ];

    protected $casts = [
        'period' => 'integer',
        'opening_quantity' => 'decimal:3',
        'closing_quantity' => 'decimal:3',
        'average_cost' => 'integer',
        'closing_average_cost' => 'integer',
        'total_value' => 'integer',
    ];

    /**
     * StockPeriodBalance belongs to a fiscal year
     */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    /**
     * StockPeriodBalance belongs to an item
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class, 'unit_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'batch_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
