<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesDocumentTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'alias' => $this->alias,
            'is_default' => (bool) $this->is_default,
            'is_system' => (bool) $this->is_system,
            'is_active' => (bool) $this->is_active,
            'document_template_id' => $this->document_template_id,
            'description' => $this->description,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
