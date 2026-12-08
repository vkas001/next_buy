<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IngestAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The device is authenticated by VerifyDeviceSignature, not a user.
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'punches' => ['required', 'array', 'min:1', 'max:500'],
            'punches.*.external_punch_id' => ['nullable', 'string', 'max:190'],
            'punches.*.employee_reference' => ['required', 'string', 'max:190'],
            'punches.*.punched_at' => ['required', 'date'],
            'punches.*.direction' => ['nullable', 'in:in,out,unknown'],
        ];
    }
}
