<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Ibiz\Modules\Masters\Models\CashDenomination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CloseTerminalSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `closing_cash` is the declared count; when `counts` are supplied the
     * service derives the closing amount from the counted denominations
     * instead (the count is authoritative).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'closing_cash' => ['required', 'integer', 'min:0'],
            'counts' => ['nullable', 'array'],
            'counts.*.cash_denomination_id' => ['required', 'integer', Rule::exists(CashDenomination::class, 'id')],
            'counts.*.count' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
