<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Ibiz\Modules\Website\Http\Resources\Concerns\SerializesWebsiteMedia;
use Ibiz\Modules\Website\Models\WebsiteProject;
use Ibiz\Modules\Website\Services\WebsiteContentSanitizer;
use Ibiz\Modules\Website\Services\WebsiteSeoNormalizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public frontend shape for a portfolio project. Rich description is
 * sanitized on serialization; audit/status/tenant fields are never exposed.
 *
 * @mixin WebsiteProject
 */
class PublicWebsiteProjectResource extends JsonResource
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
            'description' => app(WebsiteContentSanitizer::class)->sanitize($this->description),
            'client_name' => $this->client_name,
            'completed_on' => $this->completed_on?->format('Y-m-d'),
            'external_url' => $this->external_url,
            'published_at' => $this->published_at?->toISOString(),
            'is_featured' => (bool) $this->is_featured,
            'seo' => app(WebsiteSeoNormalizer::class)->normalize($this->seo),
            'categories' => PublicWebsiteCategoryResource::collection($this->whenLoaded('categories')),
            'tags' => PublicWebsiteTagResource::collection($this->whenLoaded('tags')),
            'cover_image_url' => $this->mediaUrl('cover'),
            'gallery' => $this->mediaUrls('gallery'),
            'before_after' => $this->mediaUrls('before_after'),
        ];
    }
}
