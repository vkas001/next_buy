<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Ibiz\Modules\Website\Http\Resources\Concerns\SerializesWebsiteMedia;
use Ibiz\Modules\Website\Models\WebsiteTestimonial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Authenticated management shape for a testimonial.
 *
 * @mixin WebsiteTestimonial
 */
class WebsiteTestimonialResource extends JsonResource
{
    use SerializesWebsiteMedia;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role,
            'organization' => $this->organization,
            'quote' => $this->quote,
            'rating' => $this->rating,
            'source_label' => $this->source_label,
            'project_id' => $this->project_id,
            'status' => $this->status?->value,
            'published_at' => $this->published_at?->toISOString(),
            'unpublished_at' => $this->unpublished_at?->toISOString(),
            'is_featured' => (bool) $this->is_featured,
            'sort_order' => (int) $this->sort_order,
            'avatar_url' => $this->mediaUrl('avatar'),
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'deleted_at' => $this->deleted_at?->toISOString(),
        ];
    }
}
