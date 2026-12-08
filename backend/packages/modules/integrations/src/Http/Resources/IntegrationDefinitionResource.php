<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Resources;

use Ibiz\Modules\Integrations\Models\IntegrationDefinition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IntegrationDefinition */
class IntegrationDefinitionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'display_name' => $this->display_name,
            'family' => $this->family,
            'protocol' => $this->protocol,
            'vendor' => $this->vendor,
            'capabilities' => $this->capabilities ?? [],
            'auth_type' => $this->auth_type,
            'config_schema' => $this->config_schema,
            'default_config' => $this->default_config,
            'version' => $this->version,
            'min_kernel_version' => $this->min_kernel_version,
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
        ];
    }
}
