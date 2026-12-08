<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student's leave/excuse request. On approval the covered attendance days are
 * set to `leave`.
 */
class SchoolAttendanceLeaveRequest extends Model
{
    use CompanyScoped;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    protected $table = 'school_attendance_leave_requests';

    protected $fillable = [
        'student_id',
        'from_date',
        'to_date',
        'reason',
        'status',
        'decided_by',
        'decided_at',
    ];

    protected $casts = [
        'student_id' => 'integer',
        'from_date' => 'date:Y-m-d',
        'to_date' => 'date:Y-m-d',
        'decided_at' => 'datetime',
        'decided_by' => 'integer',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(SchoolStudent::class, 'student_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(SchoolAttendanceLeaveApproval::class, 'leave_request_id')->orderBy('level');
    }
}
