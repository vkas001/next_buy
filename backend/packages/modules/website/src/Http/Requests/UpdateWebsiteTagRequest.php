<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Requests;

use Ibiz\Modules\Website\Http\Requests\Concerns\ValidatesWebsiteInput;
use Ibiz\Modules\Website\Models\WebsiteTag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWebsiteTagRequest extends FormRequest
{
    use ValidatesWebsiteInput;

    public function authorize(): bool
    {
        return $this->user()?->can('website_tag:edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = (int) $this->route('id');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => array_merge($this->slugRules(), [
                Rule::unique(WebsiteTag::class, 'slug')->ignore($id),
            ]),
        ];
    }
}
