<?php

namespace Ibiz\Modules\Masters\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CurrencyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'symbol' => $this->symbol,
            'subunit_name' => $this->subunit_name,
            'subunit_symbol' => $this->subunit_symbol,
            'subunit_to_unit' => $this->subunit_to_unit,
            'decimal_places' => $this->decimal_places,
            'format' => $this->format,
            'locale' => $this->locale,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
