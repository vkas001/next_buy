<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A room within a hostel. `occupied` is a server-maintained counter of active
 * allocations; UNIQUE(hostel_id, room_no).
 */
class SchoolHostelRoom extends Model
{
    use CompanyScoped;

    protected $table = 'school_hostel_rooms';

    protected $fillable = [
        'hostel_id',
        'room_no',
        'capacity',
        'occupied',
        'is_active',
    ];

    protected $casts = [
        'hostel_id' => 'integer',
        'capacity' => 'integer',
        'occupied' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolHostelRoom>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function hostel(): BelongsTo
    {
        return $this->belongsTo(SchoolHostel::class, 'hostel_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SchoolHostelAllocation::class, 'room_id');
    }

    public function hasFreeBed(): bool
    {
        return (int) $this->occupied < (int) $this->capacity;
    }
}
