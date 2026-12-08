<?php

declare(strict_types=1);

namespace Ibiz\Modules\GamingZone\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A playable gaming station. `status` is the live floor state; a session may
 * only start on a station that is `free`.
 */
class GzStation extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const TYPE_PC = 'pc';

    public const TYPE_CONSOLE = 'console';

    public const TYPE_VR = 'vr';

    public const TYPE_TABLE = 'table';

    /** @var array<int, string> */
    public const TYPES = [
        self::TYPE_PC,
        self::TYPE_CONSOLE,
        self::TYPE_VR,
        self::TYPE_TABLE,
    ];

    public const STATUS_FREE = 'free';

    public const STATUS_IN_USE = 'in_use';

    public const STATUS_MAINTENANCE = 'maintenance';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_FREE,
        self::STATUS_IN_USE,
        self::STATUS_MAINTENANCE,
    ];

    protected $fillable = [
        'name',
        'code',
        'station_type',
        'hourly_rate_minor',
        'status',
        'is_active',
    ];

    protected $attributes = [
        'station_type' => self::TYPE_PC,
        'hourly_rate_minor' => 0,
        'status' => self::STATUS_FREE,
        'is_active' => true,
    ];

    protected $casts = [
        'hourly_rate_minor' => 'integer',
        'is_active' => 'boolean',
    ];

    public function sessions(): HasMany
    {
        return $this->hasMany(GzSession::class, 'station_id');
    }
}
