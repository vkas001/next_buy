<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Requests;

use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Ibiz\Modules\Purchase\Models\PurchaseBill;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierPaymentRequest extends FormRequest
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
            'fiscal_year_id' => ['sometimes', 'integer', Rule::exists(FiscalYear::class, 'id')],
            'supplier_account_id' => ['sometimes', 'integer', Rule::exists(Account::class, 'id')],
            'payment_date' => ['sometimes', 'date'],
            'payment_method_id' => ['nullable', 'integer', Rule::exists(PaymentMethod::class, 'id')],
            'cash_bank_account_id' => ['nullable', 'integer', 'min:1'],
            'amount' => ['sometimes', 'integer', 'min:1'],
            'reference_no' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],

            'allocations' => ['sometimes', 'array'],
            'allocations.*.purchase_bill_id' => ['required', 'integer', Rule::exists(PurchaseBill::class, 'id')],
            'allocations.*.amount' => ['required', 'integer', 'min:1'],
        ];
    }
}
