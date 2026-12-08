<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A certification held by an employee: issued/expiry + renewal (plan §16 H11).
 * Auto-issued by LearningService on an assessment pass, or recorded manually.
 */
class LearnCertification extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REVOKED = 'revoked';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_EXPIRED,
        self::STATUS_REVOKED,
    ];

    protected $table = 'learn_certifications';

    protected $fillable = [
        'hrm_employee_id',
        'course_id',
        'title',
        'certificate_no',
        'issued_on',
        'expires_on',
        'renewal_required',
        'renewed_on',
        'status',
        'is_active',
    ];

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
        'renewal_required' => false,
        'is_active' => true,
    ];

    protected $casts = [
        'hrm_employee_id' => 'integer',
        'course_id' => 'integer',
        'issued_on' => 'date',
        'expires_on' => 'date',
        'renewal_required' => 'boolean',
        'renewed_on' => 'date',
        'is_active' => 'boolean',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(LearnCourse::class, 'course_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->isPast();
    }
}
