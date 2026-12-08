<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Models;

use App\Traits\CompanyScoped;
use App\Traits\HasTenantMedia;
use Ibiz\Modules\Website\Enums\ContentStatus;
use Ibiz\Modules\Website\Traits\WebsitePublishable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;

/**
 * Testimonial (plan §4.6). Optionally linked to a portfolio project.
 *
 * Audit/ownership columns are not fillable — they are set from the
 * authenticated user in the controller.
 */
class WebsiteTestimonial extends Model implements HasMedia
{
    use CompanyScoped, HasTenantMedia, SoftDeletes, WebsitePublishable;

    protected $table = 'website_testimonials';

    protected $fillable = [
        'name',
        'role',
        'organization',
        'quote',
        'rating',
        'source_label',
        'project_id',
        'status',
        'published_at',
        'unpublished_at',
        'is_featured',
        'sort_order',
    ];

    protected $casts = [
        'status' => ContentStatus::class,
        'rating' => 'integer',
        'project_id' => 'integer',
        'published_at' => 'datetime',
        'unpublished_at' => 'datetime',
        'is_featured' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * @return BelongsTo<WebsiteProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(WebsiteProject::class, 'project_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('avatar')->singleFile();
    }
}
