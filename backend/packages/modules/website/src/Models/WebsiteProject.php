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
 * Portfolio project (plan §4.5). Company-tier + publishable + soft-deletable.
 *
 * `created_by`/`updated_by` are not fillable — set explicitly from the
 * authenticated user, never mass-assigned.
 */
class WebsiteProject extends Model implements HasMedia
{
    use CompanyScoped, HasTenantMedia, SoftDeletes, WebsitePublishable;

    protected $table = 'website_projects';

    protected $fillable = [
        'slug',
        'title',
        'summary',
        'description',
        'client_name',
        'completed_on',
        'external_url',
        'status',
        'published_at',
        'unpublished_at',
        'is_featured',
        'sort_order',
        'seo',
    ];

    protected $casts = [
        'status' => ContentStatus::class,
        'completed_on' => 'date',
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
        return $this->belongsToMany(WebsiteCategory::class, 'website_project_category', 'project_id', 'category_id')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<WebsiteTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(WebsiteTag::class, 'website_project_tag', 'project_id', 'tag_id')
            ->withTimestamps();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->singleFile();

        $this->addMediaCollection('gallery');

        $this->addMediaCollection('before_after');
    }
}
