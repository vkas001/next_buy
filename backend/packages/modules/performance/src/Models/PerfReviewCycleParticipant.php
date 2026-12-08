<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A participant in a review cycle (plan §16 H10). `employee_id` is the reviewee
 * and `reviewer_employee_id` the person giving the review — both soft
 * references to `hrm_employees`.
 */
class PerfReviewCycleParticipant extends Model
{
    use CompanyScoped;

    public const TYPE_SELF = 'self';

    public const TYPE_MANAGER = 'manager';

    public const TYPE_PEER = 'peer';

    public const TYPE_UPWARD = 'upward';

    /** @var array<int, string> */
    public const TYPES = [self::TYPE_SELF, self::TYPE_MANAGER, self::TYPE_PEER, self::TYPE_UPWARD];

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_COMPLETED = 'completed';

    /** @var array<int, string> */
    public const STATUSES = [self::STATUS_PENDING, self::STATUS_SUBMITTED, self::STATUS_COMPLETED];

    protected $table = 'perf_review_cycle_participants';

    protected $fillable = [
        'cycle_id',
        'employee_id',
        'reviewer_employee_id',
        'review_type',
        'status',
    ];

    protected $attributes = [
        'review_type' => self::TYPE_MANAGER,
        'status' => self::STATUS_PENDING,
    ];

    protected $casts = [
        'cycle_id' => 'integer',
        'employee_id' => 'integer',
        'reviewer_employee_id' => 'integer',
    ];

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(PerfReviewCycle::class, 'cycle_id');
    }
}
