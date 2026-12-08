<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        if (tenancy()->initialized) {
            // Company context is resolved from company_assignments after
            // authentication — credentials alone are enough.
            return [
                'email' => ['nullable', 'email'],
                'username' => ['nullable', 'string', 'required_without:email'],
                'password' => ['required', 'string'],
            ];
        }

        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ];
    }
}
