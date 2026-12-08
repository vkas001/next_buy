<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A chosen modifier on an order line. The name and price delta are snapshot.
 */
class CafeOrderLineModifier extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'order_line_id',
        'modifier_id',
        'name',
        'price_delta_minor',
    ];

    protected $casts = [
        'order_line_id' => 'integer',
        'modifier_id' => 'integer',
        'price_delta_minor' => 'integer',
    ];

    public function line(): BelongsTo
    {
        return $this->belongsTo(CafeOrderLine::class, 'order_line_id');
    }
}
