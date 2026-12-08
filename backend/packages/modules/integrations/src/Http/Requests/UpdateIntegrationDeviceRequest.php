<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Requests;

use Ibiz\Modules\Integrations\Enums\DeviceMode;
use Ibiz\Modules\Integrations\Enums\DeviceStatus;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Models\IntegrationDeviceModel;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIntegrationDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $deviceId = (int) $this->route('device');
        $definitionKey = IntegrationDevice::query()->whereKey($deviceId)->value('definition_key');

        return [
            'name' => ['sometimes', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer', Rule::exists(Branch::class, 'id')],
            'external_id' => [
                'sometimes',
                'string',
                'max:190',
                Rule::unique(IntegrationDevice::class, 'external_id')
                    ->where('definition_key', $definitionKey)
                    ->ignore($deviceId),
            ],
            'serial_number' => ['nullable', 'string', 'max:190'],
            'device_model_key' => [
                'nullable',
                'string',
                'max:100',
                Rule::exists(IntegrationDeviceModel::class, 'key')
                    ->where('definition_key', $definitionKey)
                    ->where('is_active', true),
            ],
            'mode' => ['sometimes', Rule::enum(DeviceMode::class)],
            'status' => ['sometimes', Rule::enum(DeviceStatus::class)],
            'timezone' => ['nullable', 'string', 'max:64'],
            'config' => ['nullable', 'array'],
            'firmware' => ['nullable', 'string', 'max:64'],
        ];
    }
}
