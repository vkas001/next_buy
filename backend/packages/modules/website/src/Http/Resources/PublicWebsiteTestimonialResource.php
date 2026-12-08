<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Ibiz\Modules\Website\Http\Resources\Concerns\SerializesWebsiteMedia;
use Ibiz\Modules\Website\Models\WebsiteProject;
use Ibiz\Modules\Website\Models\WebsiteTestimonial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public frontend shape for a testimonial.
 *
 * Deliberately excludes moderation state, publication status, audit columns,
 * and internal notes/contact data — only the display fields the website needs
 * are exposed.
 *
 * @mixin WebsiteTestimonial
 */
class PublicWebsiteTestimonialResource extends JsonResource
{
    use SerializesWebsiteMedia;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $project = $this->whenLoaded('project');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role,
            'organization' => $this->organization,
            'quote' => $this->quote,
            'rating' => $this->rating,
            'source_label' => $this->source_label,
            'published_at' => $this->published_at?->toISOString(),
            'is_featured' => (bool) $this->is_featured,
            'avatar_url' => $this->mediaUrl('avatar'),
            'project' => $project instanceof WebsiteProject ? [
                'id' => $project->id,
                'slug' => $project->slug,
                'title' => $project->title,
            ] : null,
        ];
    }
}
