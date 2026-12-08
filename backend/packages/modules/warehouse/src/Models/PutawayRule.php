<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A directed putaway rule: incoming stock for `item_id` (or `item_group_id`)
 * is routed to `to_location_id` when the strategy is `directed`, or to the
 * first active location whose type matches the target's type when `nearest`.
 */
class PutawayRule extends Model
{
    use CompanyScoped;

    public const STRATEGY_DIRECTED = 'directed';

    public const STRATEGY_NEAREST = 'nearest';

    /** @var array<int, string> */
    public const STRATEGIES = [
        self::STRATEGY_DIRECTED,
        self::STRATEGY_NEAREST,
    ];

    protected $table = 'wh_putaway_rules';

    protected $fillable = [
        'name',
        'priority',
        'item_id',
        'item_group_id',
        'to_location_id',
        'strategy',
        'is_active',
    ];

    protected $attributes = [
        'priority' => 100,
        'strategy' => self::STRATEGY_DIRECTED,
        'is_active' => true,
    ];

    protected $casts = [
        'priority' => 'integer',
        'item_id' => 'integer',
        'item_group_id' => 'integer',
        'to_location_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class, 'to_location_id');
    }
}
