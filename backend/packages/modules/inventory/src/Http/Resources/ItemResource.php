<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use App\Http\Resources\Concerns\ExposesMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemResource extends JsonResource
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
            'item_group_id' => $this->item_group_id,
            'brand_id' => $this->brand_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'code' => $this->code,
            'description' => $this->description,
            'alias' => $this->alias,
            'print_name' => $this->print_name,
            'item_type_id' => $this->item_type_id,
            'sku_prefix' => $this->sku_prefix,
            'tax_category_id' => $this->tax_category_id,
            'hsn_code' => $this->hsn_code,
            'standard_cost' => $this->standard_cost,
            'reorder_level' => $this->reorder_level,
            'track_inventory' => $this->track_inventory,
            'is_self_manufactured' => $this->is_self_manufactured,
            'is_active' => $this->is_active,
            'metadata' => $this->metadata,
            'barcode' => $this->barcode,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'item_group' => $this->whenLoaded('itemGroup', fn () => [
                'id' => $this->itemGroup->id,
                'name' => $this->itemGroup->name,
            ]),
            'brand' => $this->whenLoaded('brand', fn () => [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
            ]),
            'item_type' => $this->whenLoaded('itemType', fn () => [
                'id' => $this->itemType->id,
                'name' => $this->itemType->name,
            ]),
            'tax_category' => $this->whenLoaded('taxCategory', fn () => [
                'id' => $this->taxCategory->id,
                'name' => $this->taxCategory->name,
            ]),
            'default_unit' => $this->whenLoaded('defaultUnit', fn () => [
                'id' => $this->defaultUnit->id,
                'name' => $this->defaultUnit->name,
            ]),
            'featured_image' => $this->mediaUrl('featured_image'),
            'featured_image_thumb' => $this->mediaUrl('featured_image', 'thumb'),
            'featured_image_media' => $this->mediaFirst('featured_image'),
            'gallery' => $this->mediaGallery('gallery'),
            'stock_masters' => $this->whenLoaded('stockMasters', fn () => $this->stockMasters->map(fn ($master) => [
                'id' => $master->id,
                'branch_id' => $master->branch_id,
                'item_variant_id' => $master->item_variant_id,
                'item_unit_id' => $master->item_unit_id,
                'opening_quantity' => $master->opening_quantity,
                'opening_value' => $master->opening_value,
                'current_quantity' => $master->current_quantity,
                'available_quantity' => $master->available_quantity,
                'reserved_quantity' => $master->reserved_quantity,
            ])->values()),
        ];
    }
}
