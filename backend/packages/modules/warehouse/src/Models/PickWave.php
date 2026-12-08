<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A pick wave: a batch of outbound reservation work released to the floor
 * (discrete / batch / zone strategy) with a draft → released → picking → picked
 * lifecycle.
 */
class PickWave extends Model
{
    use CompanyScoped;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_RELEASED = 'released';

    public const STATUS_PICKING = 'picking';

    public const STATUS_PICKED = 'picked';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_RELEASED,
        self::STATUS_PICKING,
        self::STATUS_PICKED,
        self::STATUS_CANCELLED,
    ];

    public const STRATEGY_DISCRETE = 'discrete';

    public const STRATEGY_BATCH = 'batch';

    public const STRATEGY_ZONE = 'zone';

    /** @var array<int, string> */
    public const STRATEGIES = [
        self::STRATEGY_DISCRETE,
        self::STRATEGY_BATCH,
        self::STRATEGY_ZONE,
    ];

    protected $table = 'wh_pick_waves';

    protected $fillable = [
        'wave_number',
        'branch_id',
        'location_id',
        'strategy',
        'status',
        'notes',
        'created_by',
        'released_at',
        'picked_at',
    ];

    protected $attributes = [
        'strategy' => self::STRATEGY_DISCRETE,
        'status' => self::STATUS_DRAFT,
    ];

    protected $casts = [
        'branch_id' => 'integer',
        'location_id' => 'integer',
        'created_by' => 'integer',
        'released_at' => 'datetime',
        'picked_at' => 'datetime',
    ];

    public function tasks(): HasMany
    {
        return $this->hasMany(PickTask::class, 'pick_wave_id');
    }
}
