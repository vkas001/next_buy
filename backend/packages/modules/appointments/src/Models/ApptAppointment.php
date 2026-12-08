<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A booking. The party is a soft reference to a party profile (D6/D7); a
 * vertical's own record is a soft `subject_type`/`subject_id` reference — never
 * a cross-module foreign key.
 *
 * Canonical lifecycle:
 *   scheduled → confirmed → checked_in → in_progress → completed
 *   terminal: cancelled, no_show
 */
class ApptAppointment extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_CHECKED_IN = 'checked_in';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_NO_SHOW = 'no_show';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_SCHEDULED,
        self::STATUS_CONFIRMED,
        self::STATUS_CHECKED_IN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
        self::STATUS_NO_SHOW,
    ];

    /** Legal forward transitions (idempotent repeats are allowed). */
    public const TRANSITIONS = [
        self::STATUS_SCHEDULED => [self::STATUS_CONFIRMED, self::STATUS_CHECKED_IN, self::STATUS_CANCELLED, self::STATUS_NO_SHOW],
        self::STATUS_CONFIRMED => [self::STATUS_CHECKED_IN, self::STATUS_CANCELLED, self::STATUS_NO_SHOW],
        self::STATUS_CHECKED_IN => [self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED, self::STATUS_CANCELLED],
        self::STATUS_IN_PROGRESS => [self::STATUS_COMPLETED, self::STATUS_CANCELLED],
        self::STATUS_COMPLETED => [],
        self::STATUS_CANCELLED => [],
        self::STATUS_NO_SHOW => [],
    ];

    protected $fillable = [
        'appointment_no',
        'party_profile_id',
        'subject_type',
        'subject_id',
        'department_id',
        'resource_id',
        'slot_id',
        'visit_type_id',
        'appointment_date',
        'start_time',
        'end_time',
        'status',
        'payment_status',
        'source',
        'is_revisit',
        'allow_overbook',
        'fee_minor',
        'discount_minor',
        'paid_minor',
        'complaint',
        'notes',
        'metadata',
        'cancelled_reason',
        'checked_in_at',
        'started_at',
        'completed_at',
        'cancelled_at',
        'client_uuid',
        'created_by',
    ];

    protected $casts = [
        'party_profile_id' => 'integer',
        'subject_id' => 'integer',
        'department_id' => 'integer',
        'resource_id' => 'integer',
        'slot_id' => 'integer',
        'visit_type_id' => 'integer',
        'appointment_date' => 'date:Y-m-d',
        'is_revisit' => 'boolean',
        'allow_overbook' => 'boolean',
        'fee_minor' => 'integer',
        'discount_minor' => 'integer',
        'paid_minor' => 'integer',
        'metadata' => 'array',
        'checked_in_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(ApptDepartment::class, 'department_id');
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(ApptResource::class, 'resource_id');
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(ApptSlot::class, 'slot_id');
    }

    public function visitType(): BelongsTo
    {
        return $this->belongsTo(ApptVisitType::class, 'visit_type_id');
    }

    /**
     * @param  Builder<ApptAppointment>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('status', [self::STATUS_CANCELLED, self::STATUS_COMPLETED, self::STATUS_NO_SHOW]);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED, self::STATUS_NO_SHOW], true);
    }

    public function canTransitionTo(string $status): bool
    {
        if ($status === $this->status) {
            return true; // idempotent
        }

        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
