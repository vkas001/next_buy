<?php

declare(strict_types=1);

namespace Ibiz\Modules\Resources\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An assignable unit. `parent_id` builds the room→bed (ward→bed) hierarchy.
 * `capacity` is the number of concurrent allocations the unit accepts; the
 * allocation service refuses a new booking once the active overlapping count
 * reaches it. `status` is the operator-set live state and does not change the
 * booking math.
 */
class Resource extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_FREE = 'free';

    public const STATUS_OCCUPIED = 'occupied';

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_MAINTENANCE = 'maintenance';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_FREE,
        self::STATUS_OCCUPIED,
        self::STATUS_RESERVED,
        self::STATUS_MAINTENANCE,
    ];

    protected $fillable = [
        'resource_type_id',
        'parent_id',
        'code',
        'name',
        'capacity',
        'status',
        'is_active',
    ];

    protected $attributes = [
        'capacity' => 1,
        'status' => self::STATUS_FREE,
        'is_active' => true,
    ];

    protected $casts = [
        'capacity' => 'integer',
        'is_active' => 'boolean',
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(ResourceType::class, 'resource_type_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ResourceAllocation::class, 'resource_id');
    }
}
