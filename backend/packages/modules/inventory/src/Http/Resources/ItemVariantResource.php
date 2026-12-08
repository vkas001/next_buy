<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use App\Http\Resources\Concerns\ExposesMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemVariantResource extends JsonResource
{
    use ExposesMedia;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_id' => $this->item_id,
            'tax_category_id' => $this->tax_category_id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'mpn' => $this->mpn,
            'variant_name' => $this->variant_name,
            'attr_value_1' => $this->attr_value_1,
            'attr_value_2' => $this->attr_value_2,
            'attr_value_3' => $this->attr_value_3,
            'variant_attributes' => $this->variant_attributes,
            'purchase_price' => $this->purchase_price,
            'sale_price' => $this->sale_price,
            'mrp' => $this->mrp,
            'min_sale_price' => $this->min_sale_price,
            'weight' => $this->weight,
            'length' => $this->length,
            'width' => $this->width,
            'height' => $this->height,
            'track_inventory' => $this->track_inventory,
            'minimum_stock' => $this->minimum_stock,
            'reorder_level' => $this->reorder_level,
            'reorder_quantity' => $this->reorder_quantity,
            'stock_status' => $this->stock_status,
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
            'sort_order' => $this->sort_order,
            'featured_image' => $this->mediaUrl('featured_image'),
            'featured_image_thumb' => $this->mediaUrl('featured_image', 'thumb'),
            'featured_image_media' => $this->mediaFirst('featured_image'),
            'gallery' => $this->mediaGallery('gallery'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
