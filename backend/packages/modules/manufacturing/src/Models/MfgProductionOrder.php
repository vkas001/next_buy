<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A production order built from a bill of materials.
 *
 * Canonical lifecycle:
 *   draft → planned → in_progress → completed
 *   terminal: cancelled
 */
class MfgProductionOrder extends Model
{
    use CompanyScoped;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PLANNED = 'planned';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PLANNED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    /** Legal forward transitions (idempotent repeats are allowed). */
    public const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_PLANNED, self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED],
        self::STATUS_PLANNED => [self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED],
        self::STATUS_IN_PROGRESS => [self::STATUS_COMPLETED, self::STATUS_CANCELLED],
        self::STATUS_COMPLETED => [],
        self::STATUS_CANCELLED => [],
    ];

    protected $table = 'mfg_production_orders';

    protected $fillable = [
        'order_no',
        'bom_id',
        'quantity_planned',
        'quantity_produced',
        'status',
        'planned_start',
        'planned_end',
        'started_at',
        'completed_at',
        'notes',
    ];

    protected $casts = [
        'bom_id' => 'integer',
        'quantity_planned' => 'decimal:3',
        'quantity_produced' => 'decimal:3',
        'planned_start' => 'date:Y-m-d',
        'planned_end' => 'date:Y-m-d',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<MfgBom, $this>
     */
    public function bom(): BelongsTo
    {
        return $this->belongsTo(MfgBom::class, 'bom_id');
    }

    /**
     * @param  Builder<MfgProductionOrder>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('status', [self::STATUS_COMPLETED, self::STATUS_CANCELLED]);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true);
    }

    public function canTransitionTo(string $status): bool
    {
        if ($status === $this->status) {
            return true; // idempotent
        }

        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
