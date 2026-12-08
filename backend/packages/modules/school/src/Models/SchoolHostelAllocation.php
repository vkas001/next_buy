<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's stay in a hostel room. The active row (vacated_on is null) holds
 * the bed.
 */
class SchoolHostelAllocation extends Model
{
    use CompanyScoped;

    protected $table = 'school_hostel_allocations';

    protected $fillable = [
        'student_id',
        'room_id',
        'allocated_on',
        'vacated_on',
        'is_active',
    ];

    protected $casts = [
        'student_id' => 'integer',
        'room_id' => 'integer',
        'allocated_on' => 'date:Y-m-d',
        'vacated_on' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolHostelAllocation>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(SchoolStudent::class, 'student_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(SchoolHostelRoom::class, 'room_id');
    }
}
