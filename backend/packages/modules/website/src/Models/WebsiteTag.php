<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Shared post/project tag (plan §4.3). Not soft-deleted, so deleting a tag
 * frees its slug.
 */
class WebsiteTag extends Model
{
    use CompanyScoped;

    protected $table = 'website_tags';

    protected $fillable = [
        'name',
        'slug',
    ];

    /**
     * @return BelongsToMany<WebsitePost, $this>
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(WebsitePost::class, 'website_post_tag', 'tag_id', 'post_id')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<WebsiteProject, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(WebsiteProject::class, 'website_project_tag', 'tag_id', 'project_id')
            ->withTimestamps();
    }
}
