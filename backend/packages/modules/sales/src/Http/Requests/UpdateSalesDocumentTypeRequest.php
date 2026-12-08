<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSalesDocumentTypeRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique(SalesDocumentType::class, 'name')->ignore($id)],
            'code' => ['sometimes', 'required', 'string', 'max:50', Rule::unique(SalesDocumentType::class, 'code')->ignore($id)],
            'alias' => ['nullable', 'string', 'max:50'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'document_template_id' => ['nullable', 'integer', Rule::exists(DocumentTemplate::class, 'id')],
            'description' => ['nullable', 'string'],
        ];
    }
}
