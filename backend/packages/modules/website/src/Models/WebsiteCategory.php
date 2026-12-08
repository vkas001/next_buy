<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Reusable blog/project category (plan §4.2).
 *
 * Company-tier (CompanyScoped): the query always runs against the active
 * company database, so uniqueness is per company by construction.
 */
class WebsiteCategory extends Model
{
    use CompanyScoped, SoftDeletes;

    public const TYPE_BLOG = 'blog';

    public const TYPE_PROJECT = 'project';

    protected $table = 'website_categories';

    protected $fillable = [
        'content_type',
        'name',
        'slug',
        'description',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * @return BelongsToMany<WebsitePost, $this>
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(WebsitePost::class, 'website_post_category', 'category_id', 'post_id')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<WebsiteProject, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(WebsiteProject::class, 'website_project_category', 'category_id', 'project_id')
            ->withTimestamps();
    }

    /**
     * @param  Builder<WebsiteCategory>  $query
     * @return Builder<WebsiteCategory>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<WebsiteCategory>  $query
     * @return Builder<WebsiteCategory>
     */
    public function scopeOfType(Builder $query, string $contentType): Builder
    {
        return $query->where('content_type', $contentType);
    }

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return [self::TYPE_BLOG, self::TYPE_PROJECT];
    }
}
