<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A lesson inside a course module.
 */
class LearnLesson extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const TYPE_TEXT = 'text';

    public const TYPE_VIDEO = 'video';

    public const TYPE_PDF = 'pdf';

    public const TYPE_EXTERNAL = 'external';

    public const TYPE_QUIZ = 'quiz';

    /** @var array<int, string> */
    public const CONTENT_TYPES = [
        self::TYPE_TEXT,
        self::TYPE_VIDEO,
        self::TYPE_PDF,
        self::TYPE_EXTERNAL,
        self::TYPE_QUIZ,
    ];

    protected $table = 'learn_lessons';

    protected $fillable = [
        'module_id',
        'title',
        'content_type',
        'content_url',
        'duration_minutes',
        'sort_order',
        'is_active',
    ];

    protected $attributes = [
        'content_type' => self::TYPE_TEXT,
        'sort_order' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'module_id' => 'integer',
        'duration_minutes' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function courseModule(): BelongsTo
    {
        return $this->belongsTo(LearnCourseModule::class, 'module_id');
    }
}
