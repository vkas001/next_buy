<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Requests;

use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Purchase\Models\PurchaseType;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConvertPurchaseProposalRequest extends FormRequest
{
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
            'supplier_account_id' => ['required', 'integer', Rule::exists(Account::class, 'id')],
            'purchase_type_id' => ['nullable', 'integer', Rule::exists(PurchaseType::class, 'id')],
            'branch_id' => ['nullable', 'integer', Rule::exists(Branch::class, 'id')],
            'order_date' => ['nullable', 'date'],
        ];
    }
}
