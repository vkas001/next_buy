<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A goal / OKR / KPI (plan §16 H10). `employee_id` is a soft reference to the
 * `hrm_employees` row that owns the goal (HRM is a dependency, never imported).
 */
class PerfGoal extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const TYPE_OKR = 'okr';

    public const TYPE_KPI = 'kpi';

    /** @var array<int, string> */
    public const TYPES = [self::TYPE_OKR, self::TYPE_KPI];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_ACTIVE,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'perf_goals';

    protected $fillable = [
        'employee_id',
        'title',
        'description',
        'type',
        'period',
        'target_value',
        'actual_value',
        'unit',
        'weight',
        'status',
        'due_on',
        'is_active',
    ];

    protected $attributes = [
        'type' => self::TYPE_KPI,
        'status' => self::STATUS_ACTIVE,
        'is_active' => true,
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'target_value' => 'decimal:4',
        'actual_value' => 'decimal:4',
        'weight' => 'decimal:2',
        'due_on' => 'date',
        'is_active' => 'boolean',
    ];

    /**
     * Progress toward the target as a 0..100 percentage (display only, derived
     * from target/actual so it can never drift). Zero target reports 0.
     */
    public function progressPercent(): float
    {
        $target = (float) $this->target_value;

        if ($target <= 0.0) {
            return 0.0;
        }

        return round(min(100.0, ((float) $this->actual_value / $target) * 100.0), 2);
    }
}
