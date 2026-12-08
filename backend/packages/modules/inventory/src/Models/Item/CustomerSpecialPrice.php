<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Account;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerSpecialPrice extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'account_id',
        'item_id',
        'item_unit_id',
        'special_price',
        'min_quantity',
        'valid_from',
        'valid_to',
        'reason',
        'is_active',
    ];

    protected $casts = [
        'special_price' => 'integer',
        'min_quantity' => 'decimal:3',
        'valid_from' => 'date',
        'valid_to' => 'date',
        'is_active' => 'boolean',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function itemUnit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
