<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSalesDocumentTypeRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', Rule::unique(SalesDocumentType::class, 'name')],
            'code' => ['required', 'string', 'max:50', Rule::unique(SalesDocumentType::class, 'code')],
            'alias' => ['nullable', 'string', 'max:50'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'document_template_id' => ['nullable', 'integer', Rule::exists(DocumentTemplate::class, 'id')],
            'description' => ['nullable', 'string'],
        ];
    }
}
