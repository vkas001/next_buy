<?php

declare(strict_types=1);

namespace Ibiz\Modules\Kds\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A kitchen/bar ticket (KOT). Status advances forward-only through
 * pending → in_progress → ready → served; the ticket status is the slowest
 * line's status so a ticket is only `ready` when every line is.
 */
class KdsTicket extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_READY = 'ready';

    public const STATUS_SERVED = 'served';

    /** @var array<int, string> ordered slowest → fastest. */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_IN_PROGRESS,
        self::STATUS_READY,
        self::STATUS_SERVED,
    ];

    protected $fillable = [
        'station_id',
        'ticket_no',
        'source_type',
        'source_id',
        'status',
        'notes',
        'fired_at',
        'ready_at',
        'served_at',
    ];

    protected $casts = [
        'station_id' => 'integer',
        'source_id' => 'integer',
        'fired_at' => 'datetime',
        'ready_at' => 'datetime',
        'served_at' => 'datetime',
    ];

    public function station(): BelongsTo
    {
        return $this->belongsTo(KdsStation::class, 'station_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(KdsTicketItem::class, 'ticket_id');
    }

    /** Position of a status in the forward-only ladder. */
    public static function rank(string $status): int
    {
        $rank = array_search($status, self::STATUSES, true);

        return $rank === false ? 0 : (int) $rank;
    }

    public function isTerminal(): bool
    {
        return $this->status === self::STATUS_SERVED;
    }
}
