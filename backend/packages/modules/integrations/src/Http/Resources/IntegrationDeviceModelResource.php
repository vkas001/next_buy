<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Resources;

use Ibiz\Modules\Integrations\Models\IntegrationDeviceModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IntegrationDeviceModel */
class IntegrationDeviceModelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'definition_key' => $this->definition_key,
            'key' => $this->key,
            'name' => $this->name,
            'series' => $this->series,
            'capabilities' => $this->capabilities ?? [],
            'push_versions' => $this->push_versions ?? [],
            'auth_modes' => $this->auth_modes ?? [],
            'config_schema' => $this->config_schema,
            'default_config' => $this->default_config,
            'notes' => $this->notes,
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
        ];
    }
}
