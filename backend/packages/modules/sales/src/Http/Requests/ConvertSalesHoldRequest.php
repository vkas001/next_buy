<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConvertSalesHoldRequest extends FormRequest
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
            'sales_document_type_id' => ['required', 'integer', Rule::exists(SalesDocumentType::class, 'id')],
        ];
    }
}
