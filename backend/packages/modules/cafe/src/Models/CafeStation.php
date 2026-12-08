<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cafe production station (kitchen, bar, ...). Menu items route their KOT to
 * a station; the KDS/BDS terminal reads that station's tickets.
 */
class CafeStation extends Model
{
    use CompanyScoped;

    public const TYPE_KITCHEN = 'kitchen';

    public const TYPE_BAR = 'bar';

    public const TYPE_OTHER = 'other';

    /** @var array<int, string> */
    public const TYPES = [
        self::TYPE_KITCHEN,
        self::TYPE_BAR,
        self::TYPE_OTHER,
    ];

    protected $fillable = [
        'name',
        'code',
        'type',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function tickets(): HasMany
    {
        return $this->hasMany(CafeTicket::class, 'station_id');
    }
}
