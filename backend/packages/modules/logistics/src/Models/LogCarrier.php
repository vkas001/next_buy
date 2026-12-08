<?php

declare(strict_types=1);

namespace Ibiz\Modules\Logistics\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A carrier a shipment is handed to. Company-tier (isolated by database).
 */
class LogCarrier extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'contact',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function shipments(): HasMany
    {
        return $this->hasMany(LogShipment::class, 'carrier_id');
    }
}
