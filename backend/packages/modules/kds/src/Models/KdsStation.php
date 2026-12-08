<?php

declare(strict_types=1);

namespace Ibiz\Modules\Kds\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A routing target on the kitchen/bar floor. A station may not be deleted while
 * tickets still reference it (soft delete keeps the history).
 */
class KdsStation extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const TYPE_KITCHEN = 'kitchen';

    public const TYPE_BAR = 'bar';

    /** @var array<int, string> */
    public const TYPES = [
        self::TYPE_KITCHEN,
        self::TYPE_BAR,
    ];

    protected $fillable = [
        'name',
        'code',
        'station_type',
        'sort_order',
        'is_active',
    ];

    protected $attributes = [
        'station_type' => self::TYPE_KITCHEN,
        'sort_order' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function tickets(): HasMany
    {
        return $this->hasMany(KdsTicket::class, 'station_id');
    }
}
