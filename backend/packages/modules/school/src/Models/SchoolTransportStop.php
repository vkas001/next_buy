<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An ordered stop on a transport route. `sequence` is the stop order
 * (1-based) within the route.
 */
class SchoolTransportStop extends Model
{
    use CompanyScoped;

    protected $table = 'school_transport_stops';

    protected $fillable = [
        'route_id',
        'name',
        'sequence',
        'pickup_time',
        'drop_time',
    ];

    protected $casts = [
        'route_id' => 'integer',
        'sequence' => 'integer',
    ];

    public function route(): BelongsTo
    {
        return $this->belongsTo(SchoolTransportRoute::class, 'route_id');
    }
}
