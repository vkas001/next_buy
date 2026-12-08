<?php

namespace Ibiz\Modules\Masters\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDocumentTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'is_default' => 'boolean',
            'config' => 'nullable|array',
            'header_template' => 'nullable|string',
            'body_template' => 'sometimes|required|string',
            'footer_template' => 'nullable|string',
        ];
    }
}
