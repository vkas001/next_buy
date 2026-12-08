<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CancelSalesDocumentRequest extends FormRequest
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
            'cancellation_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
