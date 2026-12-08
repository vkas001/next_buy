<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An appraisal review (plan §16 H10): a score + comments from one reviewer
 * against a reviewee, optionally part of a review cycle.
 *
 * `increment_percent` / `increment_amount_minor` are a data-record snapshot of
 * the increment recommendation resolved from the appraisal matrix — no payroll
 * effect (amounts are integer minor units).
 */
class PerfReview extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const TYPE_SELF = 'self';

    public const TYPE_MANAGER = 'manager';

    public const TYPE_PEER = 'peer';

    public const TYPE_UPWARD = 'upward';

    /** @var array<int, string> */
    public const TYPES = [self::TYPE_SELF, self::TYPE_MANAGER, self::TYPE_PEER, self::TYPE_UPWARD];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_ACKNOWLEDGED = 'acknowledged';

    /** @var array<int, string> */
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_SUBMITTED, self::STATUS_ACKNOWLEDGED];

    protected $table = 'perf_reviews';

    protected $fillable = [
        'cycle_id',
        'participant_id',
        'employee_id',
        'reviewer_employee_id',
        'review_type',
        'score',
        'comments',
        'strengths',
        'improvements',
        'increment_percent',
        'increment_amount_minor',
        'status',
        'submitted_at',
    ];

    protected $attributes = [
        'review_type' => self::TYPE_MANAGER,
        'status' => self::STATUS_DRAFT,
    ];

    protected $casts = [
        'cycle_id' => 'integer',
        'participant_id' => 'integer',
        'employee_id' => 'integer',
        'reviewer_employee_id' => 'integer',
        'score' => 'decimal:2',
        'increment_percent' => 'decimal:2',
        'increment_amount_minor' => 'integer',
        'submitted_at' => 'datetime',
    ];

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(PerfReviewCycle::class, 'cycle_id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(PerfReviewCycleParticipant::class, 'participant_id');
    }

    public function isSubmitted(): bool
    {
        return in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_ACKNOWLEDGED], true);
    }
}
