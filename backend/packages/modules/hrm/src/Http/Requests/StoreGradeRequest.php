<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreGradeRequest extends FormRequest
{
    /**
     * Authorization is route-level (`permission:hrm:grade:manage`).
     */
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
            'name' => ['required', 'string', 'max:150'],
            'level' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'min_minor' => ['nullable', 'integer'],
            'max_minor' => ['nullable', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $min = $this->input('min_minor');
            $max = $this->input('max_minor');

            if ($min !== null && $max !== null && (int) $max < (int) $min) {
                $validator->errors()->add('max_minor', 'The max minor must be greater than or equal to the min minor.');
            }
        });
    }
}
