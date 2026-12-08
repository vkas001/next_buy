<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Ibiz\Modules\Website\Http\Resources\Concerns\SerializesWebsiteMedia;
use Ibiz\Modules\Website\Models\WebsitePost;
use Ibiz\Modules\Website\Services\WebsiteContentSanitizer;
use Ibiz\Modules\Website\Services\WebsiteSeoNormalizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public frontend shape for a blog post.
 *
 * The rich body is sanitized again on serialization (defence in depth over the
 * write-time sanitization), and only frontend fields are exposed — no status,
 * audit columns, soft-delete markers, or tenant/company identifiers.
 *
 * @mixin WebsitePost
 */
class PublicWebsitePostResource extends JsonResource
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
            'body' => app(WebsiteContentSanitizer::class)->sanitize($this->body),
            'published_at' => $this->published_at?->toISOString(),
            'author_name' => $this->author_name,
            'is_featured' => (bool) $this->is_featured,
            'seo' => app(WebsiteSeoNormalizer::class)->normalize($this->seo),
            'categories' => PublicWebsiteCategoryResource::collection($this->whenLoaded('categories')),
            'tags' => PublicWebsiteTagResource::collection($this->whenLoaded('tags')),
            'cover_image_url' => $this->mediaUrl('cover'),
            'gallery' => $this->mediaUrls('gallery'),
        ];
    }
}
