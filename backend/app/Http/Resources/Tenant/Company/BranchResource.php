<?php

namespace App\Http\Resources\Tenant\Company;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BranchResource extends JsonResource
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
            // Branches live in the per-company database and have no company_id
            // column; the owning company is the active company context.
            'company_id' => config('tenant.company_id'),
            'name' => $this->name,
            'code' => $this->code,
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
            'is_active' => $this->is_active,
            'is_main' => $this->is_main,
            'is_warehouse' => $this->is_warehouse,
            'logo' => $this->getFirstMediaUrl('logo'),
            'logo_thumb' => $this->getFirstMediaUrl('logo', 'thumb'),
            'cover' => $this->getFirstMediaUrl('cover'),
            'cover_thumb' => $this->getFirstMediaUrl('cover', 'thumb'),
            'cover_preview' => $this->getFirstMediaUrl('cover', 'preview'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
