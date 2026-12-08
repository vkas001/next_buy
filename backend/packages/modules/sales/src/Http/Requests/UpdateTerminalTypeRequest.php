<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use App\Models\Tenant\Terminal\TerminalType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTerminalTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Route params resolve to the bare id string, never a bound model.
        $id = $this->route('id');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique(TerminalType::class, 'name')->ignore($id)],
            'code' => ['sometimes', 'required', 'string', 'max:255', Rule::unique(TerminalType::class, 'code')->ignore($id)],
            'description' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
