<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Ibiz\Modules\Website\Http\Resources\Concerns\SerializesWebsiteMedia;
use Ibiz\Modules\Website\Models\WebsitePost;
use Ibiz\Modules\Website\Services\WebsiteSeoNormalizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Authenticated management shape for a blog post.
 *
 * @mixin WebsitePost
 */
class WebsitePostResource extends JsonResource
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
            'excerpt' => $this->excerpt,
            'body' => $this->body,
            'status' => $this->status?->value,
            'published_at' => $this->published_at?->toISOString(),
            'unpublished_at' => $this->unpublished_at?->toISOString(),
            'author_name' => $this->author_name,
            'is_featured' => (bool) $this->is_featured,
            'sort_order' => (int) $this->sort_order,
            'seo' => app(WebsiteSeoNormalizer::class)->normalize($this->seo),
            'categories' => WebsiteCategoryResource::collection($this->whenLoaded('categories')),
            'tags' => WebsiteTagResource::collection($this->whenLoaded('tags')),
            'cover_image_url' => $this->mediaUrl('cover'),
            'gallery' => $this->mediaUrls('gallery'),
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'deleted_at' => $this->deleted_at?->toISOString(),
        ];
    }
}
