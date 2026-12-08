<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * A cross-dock record: an inbound item line routed directly to an outbound
 * document without putaway.
 */
class CrossDockRecord extends Model
{
    use CompanyScoped;

    public const STATUS_PENDING = 'pending';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_SCHEDULED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'wh_cross_dock_records';

    protected $fillable = [
        'branch_id',
        'item_id',
        'item_variant_id',
        'item_unit_id',
        'inbound_location_id',
        'outbound_location_id',
        'quantity',
        'inbound_reference_type',
        'inbound_reference_id',
        'outbound_reference_type',
        'outbound_reference_id',
        'status',
        'notes',
        'created_by',
        'completed_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected $casts = [
        'branch_id' => 'integer',
        'item_id' => 'integer',
        'item_variant_id' => 'integer',
        'item_unit_id' => 'integer',
        'inbound_location_id' => 'integer',
        'outbound_location_id' => 'integer',
        'quantity' => 'decimal:3',
        'inbound_reference_id' => 'integer',
        'outbound_reference_id' => 'integer',
        'created_by' => 'integer',
        'completed_at' => 'datetime',
    ];
}
