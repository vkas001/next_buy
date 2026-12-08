<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Company-wide student attendance policy (singleton row).
 *
 * The policy maps a punch/present-minutes observation onto a status:
 * `present_minutes < min_present_minutes` → absent; `< half_day_below_minutes`
 * → half_day; arrived after `late_after_minutes` (minus grace) → late; else
 * present. Punch capture itself is deferred (no device sink in this slice) but
 * `deriveStatus()` is the shared rule hosts/importers call.
 */
class SchoolAttendanceSetting extends Model
{
    use CompanyScoped;

    public const MODE_DAILY = 'daily';

    public const MODE_PERIOD = 'period';

    public const MODE_BOTH = 'both';

    /** @var array<int, string> */
    public const MODES = [
        self::MODE_DAILY,
        self::MODE_PERIOD,
        self::MODE_BOTH,
    ];

    protected $table = 'school_attendance_settings';

    protected $fillable = [
        'mode',
        'grace_minutes',
        'late_after_minutes',
        'half_day_below_minutes',
        'min_present_minutes',
        'count_late_as_present',
        'period_present_fraction',
    ];

    protected $casts = [
        'grace_minutes' => 'integer',
        'late_after_minutes' => 'integer',
        'half_day_below_minutes' => 'integer',
        'min_present_minutes' => 'integer',
        'count_late_as_present' => 'boolean',
        'period_present_fraction' => 'decimal:2',
    ];

    /**
     * Resolve the attendance status for an observation.
     *
     * @return string one of SchoolAttendance::STATUSES
     */
    public function deriveStatus(?int $presentMinutes, ?int $minutesLate = null): string
    {
        $present = $presentMinutes ?? 0;

        if ($present < (int) $this->min_present_minutes) {
            return $present > 0 && $present < (int) $this->half_day_below_minutes
                ? SchoolAttendance::STATUS_HALF_DAY
                : SchoolAttendance::STATUS_ABSENT;
        }

        $lateThreshold = (int) $this->late_after_minutes + (int) $this->grace_minutes;

        if ($minutesLate !== null && $minutesLate > $lateThreshold) {
            return SchoolAttendance::STATUS_LATE;
        }

        return SchoolAttendance::STATUS_PRESENT;
    }
}
