<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use App\Http\Resources\Concerns\ExposesMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemTypeResource extends JsonResource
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
            'slug' => $this->slug,
            'code' => $this->code,
            'description' => $this->description,
            'has_variants' => $this->has_variants,
            'has_attributes' => $this->has_attributes,
            'track_inventory' => $this->track_inventory,
            'has_serial_numbers' => $this->has_serial_numbers,
            'has_expiry' => $this->has_expiry,
            'has_batches' => $this->has_batches,
            'is_physical' => $this->is_physical,
            'pricing_type' => $this->pricing_type,
            'icon' => $this->icon,
            'color' => $this->color,
            'default_view' => $this->default_view,
            'requires_approval' => $this->requires_approval,
            'requires_quality_check' => $this->requires_quality_check,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'image' => $this->mediaUrl('image'),
            'image_thumb' => $this->mediaUrl('image', 'thumb'),
            'image_media' => $this->mediaFirst('image'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
