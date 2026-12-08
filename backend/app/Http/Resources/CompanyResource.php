<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyResource extends JsonResource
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
            'name' => $this->name,
            'alias' => $this->alias,
            'print_name' => $this->print_name,
            'short_name' => $this->short_name,
            'date_type' => $this->date_type,
            'category' => $this->category,
            'category_name' => $this->whenLoaded('companyCategory', fn () => $this->companyCategory?->display_name),
            'country' => $this->country,
            'state' => $this->state,
            'city' => $this->city,
            'address_line_1' => $this->address_line_1,
            'address_line_2' => $this->address_line_2,
            'pincode' => $this->pincode,
            'phone_number' => $this->phone_number,
            'email' => $this->email,
            'fax' => $this->fax,
            'website' => $this->website,
            'tax_number' => $this->tax_number,
            'tin' => $this->tin,
            'is_active' => $this->is_active,
            'tracking' => $this->tracking,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
