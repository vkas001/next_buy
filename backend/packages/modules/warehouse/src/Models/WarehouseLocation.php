<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A node in the hierarchical location tree (company → warehouse → zone → aisle
 * → rack → shelf → bin). `parent_id` makes the depth unbounded, so the same
 * table models every level; `type` labels the level for directed rules.
 */
class WarehouseLocation extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $table = 'wh_locations';

    public const TYPE_COMPANY = 'company';

    public const TYPE_WAREHOUSE = 'warehouse';

    public const TYPE_ZONE = 'zone';

    public const TYPE_AISLE = 'aisle';

    public const TYPE_RACK = 'rack';

    public const TYPE_SHELF = 'shelf';

    public const TYPE_BIN = 'bin';

    /** @var array<int, string> */
    public const TYPES = [
        self::TYPE_COMPANY,
        self::TYPE_WAREHOUSE,
        self::TYPE_ZONE,
        self::TYPE_AISLE,
        self::TYPE_RACK,
        self::TYPE_SHELF,
        self::TYPE_BIN,
    ];

    protected $fillable = [
        'parent_id',
        'branch_id',
        'type',
        'code',
        'name',
        'is_active',
    ];

    protected $attributes = [
        'type' => self::TYPE_WAREHOUSE,
        'is_active' => true,
    ];

    protected $casts = [
        'parent_id' => 'integer',
        'branch_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
