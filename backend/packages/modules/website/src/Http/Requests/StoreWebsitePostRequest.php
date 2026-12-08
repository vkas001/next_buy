<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Requests;

use Ibiz\Modules\Website\Http\Requests\Concerns\ValidatesWebsiteInput;
use Ibiz\Modules\Website\Models\WebsiteCategory;
use Ibiz\Modules\Website\Models\WebsitePost;
use Ibiz\Modules\Website\Models\WebsiteTag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWebsitePostRequest extends FormRequest
{
    use ValidatesWebsiteInput;

    public function authorize(): bool
    {
        return $this->user()?->can('website_post:create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'title' => ['required', 'string', 'max:180'],
            'slug' => array_merge($this->slugRules(), [
                Rule::unique(WebsitePost::class, 'slug'),
            ]),
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:200000'],
            'author_name' => ['nullable', 'string', 'max:150'],
            'is_featured' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'category_ids' => ['nullable', 'array', 'max:20'],
            'category_ids.*' => [
                'integer',
                Rule::exists(WebsiteCategory::class, 'id')
                    ->where('content_type', WebsiteCategory::TYPE_BLOG),
            ],
            'tag_ids' => ['nullable', 'array', 'max:30'],
            'tag_ids.*' => ['integer', Rule::exists(WebsiteTag::class, 'id')],
        ], $this->publicationRules(), $this->seoRules());
    }
}
