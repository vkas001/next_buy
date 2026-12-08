<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreContactSubmissionNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('website_contact_submission:edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'max:2000'],
        ];
    }
}
