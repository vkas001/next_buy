<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolExamination extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'name',
        'code',
        'term',
        'start_date',
        'end_date',
        'grading_scheme_id',
        'is_active',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'grading_scheme_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function examSubjects(): HasMany
    {
        return $this->hasMany(SchoolExamSubject::class, 'examination_id');
    }

    public function gradingScheme(): BelongsTo
    {
        return $this->belongsTo(SchoolGradingScheme::class, 'grading_scheme_id');
    }
}
