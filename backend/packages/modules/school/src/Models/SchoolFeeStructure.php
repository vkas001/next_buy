<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolFeeStructure extends Model
{
    use CompanyScoped;

    protected $fillable = ['name', 'academic_year_id', 'class_id', 'is_active'];

    protected $casts = [
        'academic_year_id' => 'integer',
        'class_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(SchoolFeeStructureLine::class, 'structure_id');
    }
}
