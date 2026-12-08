<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A percentage band within a grading scheme.
 */
class SchoolGradingBand extends Model
{
    use CompanyScoped;

    protected $table = 'school_grading_bands';

    protected $fillable = [
        'grading_scheme_id',
        'min_percent',
        'max_percent',
        'gpa',
        'letter',
        'remark',
        'sort_order',
    ];

    protected $casts = [
        'grading_scheme_id' => 'integer',
        'min_percent' => 'decimal:2',
        'max_percent' => 'decimal:2',
        'gpa' => 'decimal:2',
        'sort_order' => 'integer',
    ];

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(SchoolGradingScheme::class, 'grading_scheme_id');
    }
}
