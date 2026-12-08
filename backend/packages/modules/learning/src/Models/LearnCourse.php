<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A course in the learning catalogue (plan §16 H11).
 *
 * `validity_months` drives certificate expiry: when an assessment pass
 * auto-issues a certification, LearningService sets `expires_on` to
 * issued date + validity_months (null = the certificate never expires).
 */
class LearnCourse extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const MODE_ONLINE = 'online';

    public const MODE_CLASSROOM = 'classroom';

    public const MODE_BLENDED = 'blended';

    public const MODE_SELF_PACED = 'self_paced';

    /** @var array<int, string> */
    public const DELIVERY_MODES = [
        self::MODE_ONLINE,
        self::MODE_CLASSROOM,
        self::MODE_BLENDED,
        self::MODE_SELF_PACED,
    ];

    protected $table = 'learn_courses';

    protected $fillable = [
        'code',
        'title',
        'category',
        'delivery_mode',
        'duration_hours',
        'validity_months',
        'description',
        'is_active',
    ];

    protected $attributes = [
        'delivery_mode' => self::MODE_ONLINE,
        'is_active' => true,
    ];

    protected $casts = [
        'duration_hours' => 'integer',
        'validity_months' => 'integer',
        'is_active' => 'boolean',
    ];

    public function courseModules(): HasMany
    {
        return $this->hasMany(LearnCourseModule::class, 'course_id')->orderBy('sort_order');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(LearnEnrollment::class, 'course_id');
    }
}
