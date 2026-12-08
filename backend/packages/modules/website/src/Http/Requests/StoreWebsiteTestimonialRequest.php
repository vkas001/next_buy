<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Requests;

use Ibiz\Modules\Website\Http\Requests\Concerns\ValidatesWebsiteInput;
use Ibiz\Modules\Website\Models\WebsiteProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWebsiteTestimonialRequest extends FormRequest
{
    use ValidatesWebsiteInput;

    public function authorize(): bool
    {
        return $this->user()?->can('website_testimonial:create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'name' => ['required', 'string', 'max:150'],
            'role' => ['nullable', 'string', 'max:150'],
            'organization' => ['nullable', 'string', 'max:150'],
            'quote' => ['required', 'string', 'max:2000'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'source_label' => ['nullable', 'string', 'max:150'],
            'project_id' => ['nullable', 'integer', Rule::exists(WebsiteProject::class, 'id')],
            'is_featured' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ], $this->publicationRules());
    }
}
