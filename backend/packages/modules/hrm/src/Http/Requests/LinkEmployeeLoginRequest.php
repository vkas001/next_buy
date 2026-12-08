<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Requests;

use Ibiz\Modules\Hrm\Http\Requests\Concerns\ValidatesHrmInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Links an existing company-DB user to an employee (plan §3.3). Creating the
 * login ("invite") is a later phase; this endpoint stamps `user_id` for a user
 * that already exists in the company database.
 */
class LinkEmployeeLoginRequest extends FormRequest
{
    use ValidatesHrmInput;

    /**
     * Authorization is route-level (`permission:hrm:employee:edit`).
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
            'user_id' => ['required', 'integer', $this->companyExists('users')],
        ];
    }
}
