<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An assessment (quiz) attempt and its score (plan §16 H11). A recorded result
 * at or above `passing_score` passes and auto-issues a certification, linked
 * back through `certification_id`.
 */
class LearnAssessment extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PASSED = 'passed';

    public const STATUS_FAILED = 'failed';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PASSED,
        self::STATUS_FAILED,
    ];

    protected $table = 'learn_assessments';

    protected $fillable = [
        'course_id',
        'enrollment_id',
        'hrm_employee_id',
        'title',
        'max_score',
        'passing_score',
        'score',
        'attempt_no',
        'status',
        'taken_at',
        'certification_id',
        'is_active',
    ];

    protected $attributes = [
        'max_score' => 100,
        'passing_score' => 60,
        'attempt_no' => 1,
        'status' => self::STATUS_PENDING,
        'is_active' => true,
    ];

    protected $casts = [
        'course_id' => 'integer',
        'enrollment_id' => 'integer',
        'hrm_employee_id' => 'integer',
        'max_score' => 'integer',
        'passing_score' => 'integer',
        'score' => 'integer',
        'attempt_no' => 'integer',
        'taken_at' => 'datetime',
        'certification_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(LearnCourse::class, 'course_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(LearnEnrollment::class, 'enrollment_id');
    }

    public function certification(): BelongsTo
    {
        return $this->belongsTo(LearnCertification::class, 'certification_id');
    }

    public function isPassed(): bool
    {
        return $this->status === self::STATUS_PASSED;
    }
}
