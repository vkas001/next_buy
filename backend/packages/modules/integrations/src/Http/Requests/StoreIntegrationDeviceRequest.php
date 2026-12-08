<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Requests;

use Ibiz\Modules\Integrations\Enums\DeviceMode;
use Ibiz\Modules\Integrations\Enums\DeviceStatus;
use Ibiz\Modules\Integrations\Models\IntegrationDefinition;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Models\IntegrationDeviceModel;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIntegrationDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'definition_key' => [
                'required',
                'string',
                Rule::exists(IntegrationDefinition::class, 'key')->where('is_active', true),
            ],
            'name' => ['required', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer', Rule::exists(Branch::class, 'id')],
            'external_id' => [
                'required',
                'string',
                'max:190',
                Rule::unique(IntegrationDevice::class, 'external_id')
                    ->where('definition_key', $this->input('definition_key')),
            ],
            'serial_number' => ['nullable', 'string', 'max:190'],
            'device_model_key' => [
                'nullable',
                'string',
                'max:100',
                Rule::exists(IntegrationDeviceModel::class, 'key')
                    ->where('definition_key', $this->input('definition_key'))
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
