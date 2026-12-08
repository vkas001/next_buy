<?php

declare(strict_types=1);

namespace Ibiz\Modules\Tax\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LocalTaxResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'local_city' => $this->local_city,
            'default_type' => $this->default_type,
            'rate_import_export' => $this->rate_import_export,
            'rate_import_export_schg' => $this->rate_import_export_schg,
            'entry_tax' => $this->entry_tax,
            'service_tax' => $this->service_tax,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
