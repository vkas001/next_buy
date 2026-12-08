<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A charge posted to a folio (room nights, F&B, services, minibar).
 *
 * `quantity` is a decimal(19,3); `unit_price_minor` and `amount_minor` are
 * integer minor units. `amount_minor` is always computed server-side as
 * round(quantity × unit_price_minor).
 */
class HotelFolioLine extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'folio_id',
        'description',
        'quantity',
        'unit_price_minor',
        'amount_minor',
    ];

    protected $casts = [
        'folio_id' => 'integer',
        'quantity' => 'decimal:3',
        'unit_price_minor' => 'integer',
        'amount_minor' => 'integer',
    ];

    public function folio(): BelongsTo
    {
        return $this->belongsTo(HotelFolio::class, 'folio_id');
    }
}
