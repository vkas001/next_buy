<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A period slot in a section's weekly timetable. UNIQUE(section_id,
 * day_of_week, period_no). `day_of_week` is 0 (Sunday) .. 6 (Saturday).
 */
class SchoolTimetableSlot extends Model
{
    use CompanyScoped;

    protected $table = 'school_timetable_slots';

    protected $fillable = [
        'section_id',
        'day_of_week',
        'period_no',
        'start_time',
        'end_time',
        'subject_id',
        'teacher_employee_id',
        'room',
        'is_active',
    ];

    protected $casts = [
        'section_id' => 'integer',
        'day_of_week' => 'integer',
        'period_no' => 'integer',
        'subject_id' => 'integer',
        'teacher_employee_id' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolTimetableSlot>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(SchoolSection::class, 'section_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(SchoolSubject::class, 'subject_id');
    }
}
