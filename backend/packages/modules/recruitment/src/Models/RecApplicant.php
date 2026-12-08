<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An applicant and their pipeline position (plan §16 H9).
 *
 * The Kanban stages are `applied -> screened -> interview -> offer -> hired`;
 * `rejected` / `withdrawn` are terminal. `stage_sort` is derived from the
 * stage so listings return in pipeline order. `hrm_employee_id` is a soft
 * reference to the `hrm_employees` row a hired applicant is converted into.
 */
class RecApplicant extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STAGE_APPLIED = 'applied';

    public const STAGE_SCREENED = 'screened';

    public const STAGE_INTERVIEW = 'interview';

    public const STAGE_OFFER = 'offer';

    public const STAGE_HIRED = 'hired';

    public const STAGE_REJECTED = 'rejected';

    public const STAGE_WITHDRAWN = 'withdrawn';

    /** Ordered Kanban pipeline (drives `stage_sort`). */
    /** @var array<int, string> */
    public const STAGES = [
        self::STAGE_APPLIED,
        self::STAGE_SCREENED,
        self::STAGE_INTERVIEW,
        self::STAGE_OFFER,
        self::STAGE_HIRED,
    ];

    /** @var array<int, string> */
    public const ALL_STAGES = [
        self::STAGE_APPLIED,
        self::STAGE_SCREENED,
        self::STAGE_INTERVIEW,
        self::STAGE_OFFER,
        self::STAGE_HIRED,
        self::STAGE_REJECTED,
        self::STAGE_WITHDRAWN,
    ];

    /** @var array<string, int> */
    private const STAGE_ORDER = [
        self::STAGE_APPLIED => 1,
        self::STAGE_SCREENED => 2,
        self::STAGE_INTERVIEW => 3,
        self::STAGE_OFFER => 4,
        self::STAGE_HIRED => 5,
        self::STAGE_REJECTED => 98,
        self::STAGE_WITHDRAWN => 99,
    ];

    protected $table = 'rec_applicants';

    protected $fillable = [
        'requisition_id',
        'posting_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'resume_url',
        'source',
        'stage',
        'hrm_employee_id',
        'hired_at',
        'notes',
        'is_active',
    ];

    protected $attributes = [
        'stage' => self::STAGE_APPLIED,
        'stage_sort' => 1,
        'is_active' => true,
    ];

    protected $casts = [
        'requisition_id' => 'integer',
        'posting_id' => 'integer',
        'stage_sort' => 'integer',
        'hrm_employee_id' => 'integer',
        'hired_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    /**
     * Keep `stage_sort` in lock-step with `stage` when it is written.
     */
    protected function stage(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): array => [
                'stage' => $value,
                'stage_sort' => self::STAGE_ORDER[$value] ?? 0,
            ],
        );
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(RecJobRequisition::class, 'requisition_id');
    }

    public function posting(): BelongsTo
    {
        return $this->belongsTo(RecJobPosting::class, 'posting_id');
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(RecInterview::class, 'applicant_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(RecOffer::class, 'applicant_id');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.($this->last_name ?? ''));
    }

    public function isHired(): bool
    {
        return $this->stage === self::STAGE_HIRED;
    }
}
