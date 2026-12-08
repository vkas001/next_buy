<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Ibiz\Modules\Website\Models\WebsiteCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public frontend shape for a category. Exposes only frontend fields — no
 * status, ordering, audit, or soft-delete columns.
 *
 * @mixin WebsiteCategory
 */
class PublicWebsiteCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
        ];
    }
}
