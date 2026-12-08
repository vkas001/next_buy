<?php

declare(strict_types=1);

namespace Ibiz\Modules\Kds\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line on a kitchen/bar ticket. No monetary columns — KDS is operational
 * only; the billable amount stays on the originating sale/order. Lines are
 * removed with their ticket (cascade), so they are not soft-deleted.
 */
class KdsTicketItem extends Model
{
    use CompanyScoped;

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
        'ticket_id',
        'name',
        'quantity',
        'note',
        'status',
        'fired_at',
        'ready_at',
    ];

    protected $attributes = [
        'quantity' => 1,
        'status' => self::STATUS_PENDING,
    ];

    protected $casts = [
        'ticket_id' => 'integer',
        'quantity' => 'decimal:3',
        'fired_at' => 'datetime',
        'ready_at' => 'datetime',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(KdsTicket::class, 'ticket_id');
    }
}
