<?php

namespace Ibiz\Modules\Inventory\Models\Stock;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransferItem extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'stock_transfer_id',
        'line_no',
        'item_id',
        'item_unit_id',
        'batch_id',
        'stock_transaction_id',
        'stock_transaction_in_id',
        'quantity',
        'rate',
        'amount',
        'remarks',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'rate' => 'integer',
        'amount' => 'integer',
    ];

    public function stockTransfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function itemUnit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class, 'item_unit_id');
    }

    public function stockTransaction(): BelongsTo
    {
        return $this->belongsTo(StockTransaction::class);
    }

    public function stockTransactionIn(): BelongsTo
    {
        return $this->belongsTo(StockTransaction::class, 'stock_transaction_in_id');
    }
}
