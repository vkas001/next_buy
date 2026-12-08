<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Requests;

use Ibiz\Modules\Website\Http\Requests\Concerns\ValidatesWebsiteInput;
use Ibiz\Modules\Website\Models\WebsiteCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWebsiteCategoryRequest extends FormRequest
{
    use ValidatesWebsiteInput;

    public function authorize(): bool
    {
        return $this->user()?->can('website_category:edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = (int) $this->route('id');
        $existing = WebsiteCategory::withTrashed()->find($id);
        $contentType = $this->input('content_type', $existing?->content_type);

        return [
            'content_type' => ['sometimes', 'required', 'string', Rule::in(WebsiteCategory::types())],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => array_merge($this->slugRules(), [
                Rule::unique(WebsiteCategory::class, 'slug')
                    ->where('content_type', $contentType)
                    ->ignore($id),
            ]),
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
