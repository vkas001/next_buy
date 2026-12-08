<?php

declare(strict_types=1);

namespace Ibiz\Modules\Logistics\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A shipment / consignment. The shipper is a soft reference to a party profile;
 * the carrier is a same-module FK. Status is advanced only through the canonical
 * lifecycle enforced by LogisticsService.
 *
 * Canonical lifecycle:
 *   draft → dispatched → in_transit → delivered
 *   terminal: delivered, cancelled (cancel allowed from any non-terminal state)
 */
class LogShipment extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_DISPATCHED,
        self::STATUS_IN_TRANSIT,
        self::STATUS_DELIVERED,
        self::STATUS_CANCELLED,
    ];

    /** Legal forward transitions (idempotent repeats are allowed). */
    public const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_DISPATCHED, self::STATUS_CANCELLED],
        self::STATUS_DISPATCHED => [self::STATUS_IN_TRANSIT, self::STATUS_CANCELLED],
        self::STATUS_IN_TRANSIT => [self::STATUS_DELIVERED, self::STATUS_CANCELLED],
        self::STATUS_DELIVERED => [],
        self::STATUS_CANCELLED => [],
    ];

    protected $fillable = [
        'shipment_no',
        'shipper_party_profile_id',
        'carrier_id',
        'consignee_name',
        'origin',
        'destination',
        'status',
        'dispatched_at',
        'delivered_at',
        'freight_minor',
        'notes',
    ];

    protected $casts = [
        'shipper_party_profile_id' => 'integer',
        'carrier_id' => 'integer',
        'freight_minor' => 'integer',
        'dispatched_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(LogCarrier::class, 'carrier_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(LogShipmentEvent::class, 'shipment_id')
            ->orderBy('occurred_at')
            ->orderBy('id');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_DELIVERED, self::STATUS_CANCELLED], true);
    }

    public function canTransitionTo(string $status): bool
    {
        if ($status === $this->status) {
            return true; // idempotent
        }

        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
