<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A grade/class catalogue row (Grade 1 … Grade 12), year-independent.
 */
class SchoolClass extends Model
{
    use CompanyScoped;

    protected $table = 'school_classes';

    protected $fillable = [
        'name',
        'code',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolClass>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(SchoolSection::class, 'class_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(SchoolStudent::class, 'class_id');
    }
}
