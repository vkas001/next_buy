<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A hostel (boarding house). `type` is a free-text classification
 * (e.g. boys · girls · mixed).
 */
class SchoolHostel extends Model
{
    use CompanyScoped;

    protected $table = 'school_hostels';

    protected $fillable = [
        'name',
        'code',
        'type',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolHostel>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(SchoolHostelRoom::class, 'hostel_id');
    }
}
