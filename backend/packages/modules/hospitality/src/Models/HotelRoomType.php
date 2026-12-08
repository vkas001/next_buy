<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A sellable room category. `base_rate_minor` is the default nightly rate in
 * integer minor units (paisa/cents).
 */
class HotelRoomType extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'base_rate_minor',
        'capacity',
        'is_active',
    ];

    protected $casts = [
        'base_rate_minor' => 'integer',
        'capacity' => 'integer',
        'is_active' => 'boolean',
    ];

    public function rooms(): HasMany
    {
        return $this->hasMany(HotelRoom::class, 'room_type_id');
    }

    public function ratePlans(): HasMany
    {
        return $this->hasMany(HotelRatePlan::class, 'room_type_id');
    }
}
