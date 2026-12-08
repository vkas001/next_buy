<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A calendar day in the school's holiday / working-day calendar.
 */
class SchoolHoliday extends Model
{
    use CompanyScoped;

    protected $table = 'school_holidays';

    protected $fillable = [
        'academic_year_id',
        'name',
        'date',
        'date_bs',
        'is_working_day',
    ];

    protected $casts = [
        'academic_year_id' => 'integer',
        'date' => 'date:Y-m-d',
        'is_working_day' => 'boolean',
    ];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(SchoolAcademicYear::class, 'academic_year_id');
    }
}
