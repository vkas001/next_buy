<?php

declare(strict_types=1);

namespace Ibiz\Modules\GamingZone\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A timed gaming session. The rate is snapshotted at start; the amount is
 * computed by the server at end.
 */
class GzSession extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_ENDED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'station_id',
        'member_id',
        'session_no',
        'started_at',
        'ended_at',
        'rate_per_hour_minor',
        'amount_minor',
        'status',
    ];

    protected $casts = [
        'station_id' => 'integer',
        'member_id' => 'integer',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'rate_per_hour_minor' => 'integer',
        'amount_minor' => 'integer',
    ];

    public function station(): BelongsTo
    {
        return $this->belongsTo(GzStation::class, 'station_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(GzMember::class, 'member_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_ENDED, self::STATUS_CANCELLED], true);
    }
}
