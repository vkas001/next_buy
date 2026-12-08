<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CafeRecipeLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'recipe_id' => $this->recipe_id,
            'ingredient_item_id' => $this->ingredient_item_id,
            'unit_id' => $this->unit_id,
            'quantity' => (string) $this->quantity,
        ];
    }
}
