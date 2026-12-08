<?php

namespace Ibiz\Modules\Masters\Http\Requests;

use Ibiz\Modules\Masters\Support\DocumentTemplateSampleData;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PreviewDocumentTemplateRequest extends FormRequest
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
            'header_template' => 'nullable|string',
            'body_template' => 'required|string',
            'footer_template' => 'nullable|string',
            'config' => 'nullable|array',
            'sample' => 'required|in:'.implode(',', DocumentTemplateSampleData::keys()),
        ];
    }
}
