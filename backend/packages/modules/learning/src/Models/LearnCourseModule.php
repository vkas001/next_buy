<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A curriculum section within a course; lessons hang off it.
 */
class LearnCourseModule extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $table = 'learn_course_modules';

    protected $fillable = [
        'course_id',
        'title',
        'description',
        'sort_order',
        'is_active',
    ];

    protected $attributes = [
        'sort_order' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'course_id' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(LearnCourse::class, 'course_id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(LearnLesson::class, 'module_id')->orderBy('sort_order');
    }
}
