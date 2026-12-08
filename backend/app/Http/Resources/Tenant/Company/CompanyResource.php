<?php

namespace App\Http\Resources\Tenant\Company;

use Ibiz\Modules\Masters\Http\Resources\CompanyCurrencySettingResource;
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
            'country' => $this->country,
            'state' => $this->state,
            'city' => $this->city,
            'address_line_1' => $this->address_line_1,
            'address_line_2' => $this->address_line_2,
            'pincode' => $this->pincode,
            'is_active' => $this->is_active,
            'phone_number' => $this->phone_number,
            'email' => $this->email,
            'fax' => $this->fax,
            'website' => $this->website,
            'tax_number' => $this->tax_number,
            'tin' => $this->tin,
            'logo' => $this->getFirstMediaUrl('logo'),
            'logo_thumb' => $this->getFirstMediaUrl('logo', 'thumb'),
            'cover' => $this->getFirstMediaUrl('cover'),
            'cover_thumb' => $this->getFirstMediaUrl('cover', 'thumb'),
            'cover_preview' => $this->getFirstMediaUrl('cover', 'preview'),
            'branches' => BranchResource::collection($this->whenLoaded('branches')),
            'company_currency_setting' => new CompanyCurrencySettingResource($this->whenLoaded('companyCurrencySetting')),
            'attributes' => CompanyAttributeResource::collection($this->whenLoaded('attributes')),
        ];
    }
}
