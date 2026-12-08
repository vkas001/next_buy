<?php

namespace Ibiz\Modules\Sales\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Inventory\Models\Stock\StockBatch;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesDocumentItem extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'sales_document_id',
        'line_no',
        'item_id',
        'item_variant_id',
        'item_unit_id',
        'stock_batch_id',
        'description',
        'quantity',
        'unit_price',
        'unit_cost',
        'discount_percent',
        'discount_amount',
        'discount_type',
        'tax_id',
        'tax_percent',
        'tax_amount',
        'vat_rate',
        'net_amount',
        'cess_percent',
        'cess_amount',
        'promotion_id',
        'promotion_discount',
        'quantity_delivered',
        'quantity_invoiced',
        'quantity_returned',
        'status',
        'notes',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_price' => 'integer',
        'unit_cost' => 'integer',
        'discount_percent' => 'decimal:2',
        'discount_amount' => 'integer',
        'tax_percent' => 'decimal:2',
        'tax_amount' => 'integer',
        'vat_rate' => 'decimal:2',
        'net_amount' => 'integer',
        'cess_percent' => 'decimal:2',
        'cess_amount' => 'integer',
        'promotion_discount' => 'integer',
        'quantity_delivered' => 'decimal:3',
        'quantity_invoiced' => 'decimal:3',
        'quantity_returned' => 'decimal:3',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class, 'item_unit_id');
    }

    public function itemVariant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'item_variant_id');
    }

    public function stockBatch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class, 'tax_id');
    }
}
