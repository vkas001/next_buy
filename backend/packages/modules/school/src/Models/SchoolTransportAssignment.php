<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's assignment to a transport route and (optionally) a boarding stop.
 * UNIQUE(student_id, route_id).
 */
class SchoolTransportAssignment extends Model
{
    use CompanyScoped;

    protected $table = 'school_transport_assignments';

    protected $fillable = [
        'student_id',
        'route_id',
        'stop_id',
        'is_active',
    ];

    protected $casts = [
        'student_id' => 'integer',
        'route_id' => 'integer',
        'stop_id' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolTransportAssignment>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(SchoolStudent::class, 'student_id');
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(SchoolTransportRoute::class, 'route_id');
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(SchoolTransportStop::class, 'stop_id');
    }
}
