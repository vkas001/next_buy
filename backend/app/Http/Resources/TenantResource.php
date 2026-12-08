<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TenantResource extends JsonResource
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
            'name' => $this->name ?? null,
            'package_id' => $this->package_id,
            'package_expires_at' => $this->package_expires_at?->toISOString(),
            'is_active' => $this->is_active,
            'is_package_active' => $this->isPackageActive(),
            'max_users' => $this->max_users,
            'max_companies' => $this->max_companies,
            'max_storage_mb' => $this->max_storage_mb,
            'data' => $this->data,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'package' => new PackageResource($this->whenLoaded('package')),
            'domains' => DomainResource::collection($this->whenLoaded('domains')),
        ];
    }
}
