<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A physical serialised unit of an item (`ItemType.has_serial_numbers`).
 * Created on inbound and marked issued on outbound.
 */
class ItemSerial extends Model
{
    use CompanyScoped, HasFactory;

    protected $table = 'item_serials';

    protected $fillable = [
        'item_id',
        'item_variant_id',
        'branch_id',
        'serial_number',
        'status',
        'stock_batch_id',
        'reference_type',
        'reference_id',
        'issued_at',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function scopeInStock($query)
    {
        return $query->where('status', 'in_stock');
    }
}
