<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A configurable grading scheme (company data). Bands map a percentage range to
 * a letter/GPA; the scheme is attached to an examination.
 */
class SchoolGradingScheme extends Model
{
    use CompanyScoped;

    protected $table = 'school_grading_schemes';

    protected $fillable = [
        'name',
        'code',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolGradingScheme>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function bands(): HasMany
    {
        return $this->hasMany(SchoolGradingBand::class, 'grading_scheme_id')->orderBy('min_percent');
    }
}
