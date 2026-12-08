<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceList extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'price_tier_id',
        'name',
        'code',
        'valid_from',
        'valid_to',
        'is_default',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'valid_from' => 'date',
        'valid_to' => 'date',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function priceTier(): BelongsTo
    {
        return $this->belongsTo(PriceTier::class);
    }
}
