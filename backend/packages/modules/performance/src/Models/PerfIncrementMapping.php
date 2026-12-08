<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Appraisal -> increment matrix band (plan §16 H10): a `min_score`..`max_score`
 * range mapped to an increment percentage and/or integer minor-unit amount.
 * Applies a recommendation only — this module never moves money.
 */
class PerfIncrementMapping extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $table = 'perf_increment_mappings';

    protected $fillable = [
        'name',
        'min_score',
        'max_score',
        'increment_percent',
        'increment_amount_minor',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'min_score' => 'decimal:2',
        'max_score' => 'decimal:2',
        'increment_percent' => 'decimal:2',
        'increment_amount_minor' => 'integer',
        'is_active' => 'boolean',
    ];

    public function covers(float $score): bool
    {
        return $score >= (float) $this->min_score && $score <= (float) $this->max_score;
    }
}
