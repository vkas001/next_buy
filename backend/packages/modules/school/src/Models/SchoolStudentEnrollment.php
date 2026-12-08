<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's enrollment for one academic year (year-to-year progression unit).
 */
class SchoolStudentEnrollment extends Model
{
    use CompanyScoped;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PROMOTED = 'promoted';

    public const STATUS_TRANSFERRED = 'transferred';

    public const STATUS_GRADUATED = 'graduated';

    public const STATUS_LEFT = 'left';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PROMOTED,
        self::STATUS_TRANSFERRED,
        self::STATUS_GRADUATED,
        self::STATUS_LEFT,
    ];

    protected $table = 'school_student_enrollments';

    protected $fillable = [
        'student_id',
        'academic_year_id',
        'section_id',
        'roll_no',
        'status',
        'joined_on',
        'left_on',
    ];

    protected $casts = [
        'student_id' => 'integer',
        'academic_year_id' => 'integer',
        'section_id' => 'integer',
        'joined_on' => 'date:Y-m-d',
        'left_on' => 'date:Y-m-d',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(SchoolStudent::class, 'student_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(SchoolAcademicYear::class, 'academic_year_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(SchoolSection::class, 'section_id');
    }
}
