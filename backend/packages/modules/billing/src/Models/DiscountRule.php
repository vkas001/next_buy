<?php

namespace Ibiz\Modules\Billing\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscountRule extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'discount_structure_id',
        'min_quantity',
        'max_quantity',
        'discount_value',
    ];

    protected $casts = [
        'min_quantity' => 'decimal:3',
        'max_quantity' => 'decimal:3',
        'discount_value' => 'decimal:2',
    ];

    public function discountStructure(): BelongsTo
    {
        return $this->belongsTo(DiscountStructure::class);
    }
}
