<?php

declare(strict_types=1);

namespace Ibiz\Modules\Logistics\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tracking event for a shipment (customer-visible movement history).
 */
class LogShipmentEvent extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'shipment_id',
        'status',
        'location',
        'occurred_at',
        'remarks',
    ];

    protected $casts = [
        'shipment_id' => 'integer',
        'occurred_at' => 'datetime',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(LogShipment::class, 'shipment_id');
    }
}
