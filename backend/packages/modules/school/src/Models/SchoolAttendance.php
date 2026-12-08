<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-student, per-day attendance. UNIQUE(student_id, date).
 *
 * Statuses: present · absent · late · excused.
 */
class SchoolAttendance extends Model
{
    use CompanyScoped;

    public const STATUS_PRESENT = 'present';

    public const STATUS_ABSENT = 'absent';

    public const STATUS_LATE = 'late';

    public const STATUS_EXCUSED = 'excused';

    public const STATUS_HALF_DAY = 'half_day';

    public const STATUS_LEAVE = 'leave';

    public const STATUS_HOLIDAY = 'holiday';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_PRESENT,
        self::STATUS_ABSENT,
        self::STATUS_LATE,
        self::STATUS_EXCUSED,
        self::STATUS_HALF_DAY,
        self::STATUS_LEAVE,
        self::STATUS_HOLIDAY,
    ];

    protected $table = 'school_attendance';

    protected $fillable = [
        'student_id',
        'section_id',
        'date',
        'status',
        'remarks',
        'entered_by',
    ];

    protected $casts = [
        'student_id' => 'integer',
        'section_id' => 'integer',
        'date' => 'date:Y-m-d',
        'entered_by' => 'integer',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(SchoolStudent::class, 'student_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(SchoolSection::class, 'section_id');
    }
}
