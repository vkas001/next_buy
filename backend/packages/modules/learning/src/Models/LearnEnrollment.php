<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An employee's enrollment on a course with progress/completion (plan §16 H11).
 * `hrm_employee_id` is a soft reference to `hrm_employees` (no cross-module FK).
 */
class LearnEnrollment extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_ENROLLED = 'enrolled';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_DROPPED = 'dropped';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_ENROLLED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_DROPPED,
    ];

    protected $table = 'learn_enrollments';

    protected $fillable = [
        'course_id',
        'hrm_employee_id',
        'status',
        'progress_percent',
        'enrolled_on',
        'started_at',
        'completed_at',
        'is_active',
    ];

    protected $attributes = [
        'status' => self::STATUS_ENROLLED,
        'progress_percent' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'course_id' => 'integer',
        'hrm_employee_id' => 'integer',
        'progress_percent' => 'integer',
        'enrolled_on' => 'date',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(LearnCourse::class, 'course_id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(LearnAssessment::class, 'enrollment_id');
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }
}
