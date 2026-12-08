<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kitchen / bar order ticket (KOT/BOT) fired to a station. `fired_at` anchors
 * the KDS timer; the status timestamps drive the colour-coded age.
 */
class CafeTicket extends Model
{
    use CompanyScoped;

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_READY = 'ready';

    public const STATUS_SERVED = 'served';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_IN_PROGRESS,
        self::STATUS_READY,
        self::STATUS_SERVED,
    ];

    protected $fillable = [
        'order_id',
        'station_id',
        'ticket_no',
        'status',
        'fired_at',
        'started_at',
        'ready_at',
        'served_at',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'station_id' => 'integer',
        'fired_at' => 'datetime',
        'started_at' => 'datetime',
        'ready_at' => 'datetime',
        'served_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(CafeOrder::class, 'order_id');
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(CafeStation::class, 'station_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CafeTicketItem::class, 'ticket_id');
    }
}
