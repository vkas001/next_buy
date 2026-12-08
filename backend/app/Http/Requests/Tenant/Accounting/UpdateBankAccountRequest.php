<?php

namespace App\Http\Requests\Tenant\Accounting;

use Ibiz\Modules\Accounting\Models\Account;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBankAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $accountId = $this->route('account');
        $bankAccountId = $this->route('bankAccount');

        return [
            'bank_name' => ['required', 'string', 'max:255'],
            'account_number' => [
                'required',
                'string',
                'max:255',
                Rule::unique('bank_accounts', 'account_number')
                    ->where('bankable_id', $accountId)
                    ->where('bankable_type', Account::class)
                    ->ignore($bankAccountId),
            ],
            'account_holder_name' => ['nullable', 'string', 'max:255'],
            'bank_code' => ['nullable', 'string', 'max:255'],
            'branch_name' => ['nullable', 'string', 'max:255'],
            'swift_code' => ['nullable', 'string', 'max:255'],
            'routing_number' => ['nullable', 'string', 'max:255'],
            'account_type' => ['nullable', 'in:savings,current,checking,other'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
