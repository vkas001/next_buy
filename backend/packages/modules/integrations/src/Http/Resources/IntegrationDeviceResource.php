<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Resources;

use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IntegrationDevice */
class IntegrationDeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $model = $this->catalogModel();

        return [
            'id' => $this->id,
            'definition_key' => $this->definition_key,
            'name' => $this->name,
            'branch_id' => $this->branch_id,
            'external_id' => $this->external_id,
            'serial_number' => $this->serial_number,
            'device_model_key' => $this->device_model_key,
            'device_model' => $model === null ? null : [
                'key' => $model->key,
                'name' => $model->name,
                'series' => $model->series,
                'capabilities' => $model->capabilities ?? [],
                'push_versions' => $model->push_versions ?? [],
                'auth_modes' => $model->auth_modes ?? [],
            ],
            'mode' => $this->mode?->value,
            'status' => $this->status?->value,
            'timezone' => $this->timezone,
            'config' => $this->redactConfig($this->config),
            'key_prefix' => $this->key_prefix,
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'last_sync_at' => $this->last_sync_at?->toIso8601String(),
            'firmware' => $this->firmware,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Never serialize secret material held in the non-secret `config` blob
     * (plan §3.7/§14). Secret-ish keys are dropped from the response.
     *
     * @param  array<string, mixed>|null  $config
     * @return array<string, mixed>|null
     */
    private function redactConfig(?array $config): ?array
    {
        if ($config === null) {
            return null;
        }

        $redacted = [];

        foreach ($config as $key => $value) {
            if (preg_match('/secret|password|token|comm_key|api_key|private/i', (string) $key) === 1) {
                continue;
            }

            $redacted[$key] = $value;
        }

        return $redacted;
    }
}
