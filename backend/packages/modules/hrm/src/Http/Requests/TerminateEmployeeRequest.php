<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TerminateEmployeeRequest extends FormRequest
{
    /**
     * Authorization is route-level (`permission:hrm:employee:terminate`).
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
            'exited_on' => ['nullable', 'date'],
            'exited_on_bs' => ['nullable', 'string', 'max:16'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
