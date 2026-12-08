<?php

namespace Ibiz\Modules\Purchase\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReturnItem extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'purchase_return_id',
        'purchase_bill_item_id',
        'item_id',
        'item_variant_id',
        'item_unit_id',
        'warehouse_id',
        'line_no',
        'quantity',
        'rate',
        'discount_amount',
        'taxable_amount',
        'tax_rate',
        'tax_amount',
        'line_total',
        'reason',
        'notes',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'rate' => 'integer',
        'discount_amount' => 'integer',
        'taxable_amount' => 'integer',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'integer',
        'line_total' => 'integer',
    ];

    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    public function purchaseBillItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseBillItem::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function itemVariant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'item_variant_id');
    }

    public function itemUnit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class, 'item_unit_id');
    }
}
