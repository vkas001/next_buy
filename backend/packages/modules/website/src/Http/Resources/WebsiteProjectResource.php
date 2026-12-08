<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Ibiz\Modules\Website\Http\Resources\Concerns\SerializesWebsiteMedia;
use Ibiz\Modules\Website\Models\WebsiteProject;
use Ibiz\Modules\Website\Services\WebsiteSeoNormalizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Authenticated management shape for a portfolio project.
 *
 * @mixin WebsiteProject
 */
class WebsiteProjectResource extends JsonResource
{
    use SerializesWebsiteMedia;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'summary' => $this->summary,
            'description' => $this->description,
            'client_name' => $this->client_name,
            'completed_on' => $this->completed_on?->format('Y-m-d'),
            'external_url' => $this->external_url,
            'status' => $this->status?->value,
            'published_at' => $this->published_at?->toISOString(),
            'unpublished_at' => $this->unpublished_at?->toISOString(),
            'is_featured' => (bool) $this->is_featured,
            'sort_order' => (int) $this->sort_order,
            'seo' => app(WebsiteSeoNormalizer::class)->normalize($this->seo),
            'categories' => WebsiteCategoryResource::collection($this->whenLoaded('categories')),
            'tags' => WebsiteTagResource::collection($this->whenLoaded('tags')),
            'cover_image_url' => $this->mediaUrl('cover'),
            'gallery' => $this->mediaUrls('gallery'),
            'before_after' => $this->mediaUrls('before_after'),
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'deleted_at' => $this->deleted_at?->toISOString(),
        ];
    }
}
