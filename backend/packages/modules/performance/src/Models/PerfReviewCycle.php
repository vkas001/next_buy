<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An appraisal review cycle (plan §16 H10): `draft -> open -> closed`.
 */
class PerfReviewCycle extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    /** @var array<int, string> */
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_OPEN, self::STATUS_CLOSED];

    protected $table = 'perf_review_cycles';

    protected $fillable = [
        'name',
        'description',
        'period_from',
        'period_to',
        'status',
        'opened_at',
        'closed_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected $casts = [
        'period_from' => 'date',
        'period_to' => 'date',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function participants(): HasMany
    {
        return $this->hasMany(PerfReviewCycleParticipant::class, 'cycle_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PerfReview::class, 'cycle_id');
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }
}
