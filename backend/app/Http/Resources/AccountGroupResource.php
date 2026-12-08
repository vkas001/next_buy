<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountGroupResource extends JsonResource
{
    /**
     * Transform the account group into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'alias' => $this->alias,
            'code' => $this->code,
            'description' => $this->description,
            'group_nature' => $this->group_nature,
            'normal_balance_type' => $this->normal_balance_type,
            'parent_id' => $this->parent_id,
            'path' => $this->path,
            'depth' => $this->depth,
            'level' => $this->depth,
            'display_order' => $this->display_order,
            'is_system' => (bool) $this->is_system,
            'is_default' => (bool) $this->is_default,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'deleted_at' => $this->deleted_at?->toISOString(),
        ];
    }
}
