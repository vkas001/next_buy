<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Models;

use App\Traits\CompanyScoped;
use App\Traits\HasTenantMedia;
use Ibiz\Modules\Website\Enums\ContentStatus;
use Ibiz\Modules\Website\Traits\WebsitePublishable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;

/**
 * Blog post (plan §4.4). Company-tier + publishable + soft-deletable.
 *
 * Audit/ownership columns (created_by, updated_by) are deliberately NOT
 * fillable — they are set from the authenticated user in the controller and
 * can never be mass-assigned from request input.
 */
class WebsitePost extends Model implements HasMedia
{
    use CompanyScoped, HasTenantMedia, SoftDeletes, WebsitePublishable;

    protected $table = 'website_posts';

    protected $fillable = [
        'slug',
        'title',
        'excerpt',
        'body',
        'status',
        'published_at',
        'unpublished_at',
        'author_name',
        'is_featured',
        'sort_order',
        'seo',
    ];

    protected $casts = [
        'status' => ContentStatus::class,
        'published_at' => 'datetime',
        'unpublished_at' => 'datetime',
        'is_featured' => 'boolean',
        'sort_order' => 'integer',
        'seo' => 'array',
    ];

    /**
     * @return BelongsToMany<WebsiteCategory, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(WebsiteCategory::class, 'website_post_category', 'post_id', 'category_id')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<WebsiteTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(WebsiteTag::class, 'website_post_tag', 'post_id', 'tag_id')
            ->withTimestamps();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->singleFile();

        $this->addMediaCollection('gallery');
    }
}
