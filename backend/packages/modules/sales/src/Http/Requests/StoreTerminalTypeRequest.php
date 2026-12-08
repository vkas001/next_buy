<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use App\Models\Tenant\Terminal\TerminalType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTerminalTypeRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(TerminalType::class, 'name')],
            'code' => ['required', 'string', 'max:255', Rule::unique(TerminalType::class, 'code')],
            'description' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedWithDefaults(): array
    {
        $validated = $this->validated();

        $validated['is_active'] ??= true;

        return $validated;
    }
}
