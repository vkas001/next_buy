<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A transport route with its flat fee. `fee_minor` is integer minor units.
 */
class SchoolTransportRoute extends Model
{
    use CompanyScoped;

    protected $table = 'school_transport_routes';

    protected $fillable = [
        'name',
        'code',
        'fee_minor',
        'is_active',
    ];

    protected $casts = [
        'fee_minor' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolTransportRoute>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function stops(): HasMany
    {
        return $this->hasMany(SchoolTransportStop::class, 'route_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(SchoolTransportAssignment::class, 'route_id');
    }
}
