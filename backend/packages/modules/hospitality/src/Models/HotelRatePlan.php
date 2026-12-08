<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A price plan for a room type, optionally bounded by a validity window.
 * `price_minor` is an integer-minor nightly rate.
 */
class HotelRatePlan extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'room_type_id',
        'name',
        'price_minor',
        'valid_from',
        'valid_to',
        'is_active',
    ];

    protected $casts = [
        'room_type_id' => 'integer',
        'price_minor' => 'integer',
        'valid_from' => 'date:Y-m-d',
        'valid_to' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(HotelRoomType::class, 'room_type_id');
    }
}
