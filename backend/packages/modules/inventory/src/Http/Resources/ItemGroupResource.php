<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use App\Http\Resources\Concerns\ExposesMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemGroupResource extends JsonResource
{
    use ExposesMedia;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'alias' => $this->alias,
            'print_name' => $this->print_name,
            'code' => $this->code,
            'description' => $this->description,
            'parent_id' => $this->parent_id,
            'path' => $this->path,
            'depth' => $this->depth,
            'display_order' => $this->display_order,
            'is_primary' => $this->is_primary,
            'is_default' => $this->is_default,
            'is_system' => $this->is_system,
            'is_active' => $this->is_active,
            'tax_category_id' => $this->tax_category_id,
            'metadata' => $this->metadata,
            'image' => $this->mediaUrl('image'),
            'image_thumb' => $this->mediaUrl('image', 'thumb'),
            'image_media' => $this->mediaFirst('image'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
