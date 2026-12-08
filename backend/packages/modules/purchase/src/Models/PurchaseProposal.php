<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A suggested replenishment line generated from the reorder point of an item's
 * stock master (inventory design §7). Read-mostly: generated, then converted to
 * a draft PO or dismissed.
 */
class PurchaseProposal extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'branch_id',
        'item_id',
        'item_variant_id',
        'supplier_account_id',
        'available_quantity',
        'reorder_level',
        'target_quantity',
        'suggested_quantity',
        'status',
        'purchase_order_id',
        'generated_at',
    ];

    protected $casts = [
        'available_quantity' => 'decimal:3',
        'reorder_level' => 'decimal:3',
        'target_quantity' => 'decimal:3',
        'suggested_quantity' => 'decimal:3',
        'supplier_account_id' => 'integer',
        'generated_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function itemVariant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
