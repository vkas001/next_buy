<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use App\Models\Tenant\Terminal\Terminal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OpenTerminalSessionRequest extends FormRequest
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
            'terminal_id' => ['required', 'integer', Rule::exists(Terminal::class, 'id')],
            'opening_cash' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
