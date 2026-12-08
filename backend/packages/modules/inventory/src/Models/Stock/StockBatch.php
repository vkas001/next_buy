<?php

namespace Ibiz\Modules\Inventory\Models\Stock;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Stock\StockBatchFactory;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockBatch extends Model
{
    /** @use HasFactory<StockBatchFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'branch_id',
        'item_id',
        'item_variant_id',
        'batch_number',
        'supplier_batch_number',
        'manufacturing_date',
        'expiry_date',
        'received_date',
        'initial_quantity',
        'current_quantity',
        'unit_cost',
        'status',
        'reference_type',
        'reference_id',
    ];

    protected $casts = [
        'manufacturing_date' => 'date',
        'expiry_date' => 'date',
        'received_date' => 'date',
        'initial_quantity' => 'decimal:3',
        'current_quantity' => 'decimal:3',
        'unit_cost' => 'integer',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function itemVariant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class);
    }

    public function currentStock(): HasMany
    {
        return $this->hasMany(StockMaster::class, 'item_id', 'item_id');
    }
}
