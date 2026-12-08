<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A physical room. `status` is the housekeeping/occupancy state:
 * available | occupied | maintenance.
 */
class HotelRoom extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_OCCUPIED = 'occupied';

    public const STATUS_MAINTENANCE = 'maintenance';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_AVAILABLE,
        self::STATUS_OCCUPIED,
        self::STATUS_MAINTENANCE,
    ];

    protected $fillable = [
        'room_type_id',
        'number',
        'floor',
        'status',
        'is_active',
    ];

    protected $casts = [
        'room_type_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(HotelRoomType::class, 'room_type_id');
    }
}
