<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HospBed extends Model
{
    use CompanyScoped;

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_OCCUPIED = 'occupied';

    public const STATUS_MAINTENANCE = 'maintenance';

    /** @var array<int, string> */
    public const STATUSES = [self::STATUS_AVAILABLE, self::STATUS_OCCUPIED, self::STATUS_MAINTENANCE];

    protected $fillable = ['ward_id', 'number', 'category', 'daily_rate_minor', 'status', 'is_active'];

    protected $attributes = [
        'daily_rate_minor' => 0,
        'status' => self::STATUS_AVAILABLE,
        'is_active' => true,
    ];

    protected $casts = [
        'ward_id' => 'integer',
        'daily_rate_minor' => 'integer',
        'is_active' => 'boolean',
    ];

    public function ward(): BelongsTo
    {
        return $this->belongsTo(HospWard::class, 'ward_id');
    }

    /**
     * @param  Builder<HospBed>  $query
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_AVAILABLE)->where('is_active', true);
    }
}
