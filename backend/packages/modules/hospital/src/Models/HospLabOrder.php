<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HospLabOrder extends Model
{
    use CompanyScoped;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ORDERED = 'ordered';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_ORDERED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    /** Legal forward transitions. */
    public const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_ORDERED, self::STATUS_CANCELLED],
        self::STATUS_ORDERED => [self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED],
        self::STATUS_IN_PROGRESS => [self::STATUS_COMPLETED, self::STATUS_CANCELLED],
        self::STATUS_COMPLETED => [],
        self::STATUS_CANCELLED => [],
    ];

    protected $fillable = [
        'order_no',
        'patient_id',
        'encounter_id',
        'ordered_at',
        'status',
        'notes',
        'total_minor',
        'ordered_by',
    ];

    protected $casts = [
        'patient_id' => 'integer',
        'encounter_id' => 'integer',
        'ordered_at' => 'datetime',
        'total_minor' => 'integer',
        'ordered_by' => 'integer',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(HospPatient::class, 'patient_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(HospLabOrderLine::class, 'order_id');
    }

    public function canTransitionTo(string $status): bool
    {
        if ($status === $this->status) {
            return true; // idempotent
        }

        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
