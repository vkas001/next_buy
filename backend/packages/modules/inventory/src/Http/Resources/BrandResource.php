<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use App\Http\Resources\Concerns\ExposesMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BrandResource extends JsonResource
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
            'code' => $this->code,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'logo' => $this->mediaUrl('logo'),
            'logo_thumb' => $this->mediaUrl('logo', 'thumb'),
            'logo_media' => $this->mediaFirst('logo'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
