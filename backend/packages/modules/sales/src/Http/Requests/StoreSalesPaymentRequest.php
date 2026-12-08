<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSalesPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only inputs are validated; `payment_number`, `change_due`, `payment_status`,
     * the creator and every total are server-owned (skill D6). Company-tier
     * tables use model-based rules so they resolve on the company connection.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sales_document_id' => ['required', 'integer', Rule::exists(SalesDocument::class, 'id')],
            'fiscal_year_id' => ['nullable', 'integer', Rule::exists(FiscalYear::class, 'id')],
            'payment_method_id' => ['nullable', 'integer', Rule::exists(PaymentMethod::class, 'id')],
            'payment_date' => ['required', 'date'],
            'payment_type' => ['nullable', 'string', Rule::in(['cash', 'card', 'cheque', 'bank', 'online', 'mobile', 'wallet', 'other'])],
            'amount' => ['required', 'integer', 'min:1'],
            'tender_amount' => ['nullable', 'integer', 'min:0'],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
