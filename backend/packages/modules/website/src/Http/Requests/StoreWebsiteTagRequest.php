<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Requests;

use Ibiz\Modules\Website\Http\Requests\Concerns\ValidatesWebsiteInput;
use Ibiz\Modules\Website\Models\WebsiteTag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWebsiteTagRequest extends FormRequest
{
    use ValidatesWebsiteInput;

    public function authorize(): bool
    {
        return $this->user()?->can('website_tag:create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'slug' => array_merge($this->slugRules(), [
                Rule::unique(WebsiteTag::class, 'slug'),
            ]),
        ];
    }
}
