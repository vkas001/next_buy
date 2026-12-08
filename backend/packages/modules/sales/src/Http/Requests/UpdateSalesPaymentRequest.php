<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSalesPaymentRequest extends FormRequest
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
            'sales_document_id' => ['sometimes', 'integer', Rule::exists(SalesDocument::class, 'id')],
            'fiscal_year_id' => ['nullable', 'integer', Rule::exists(FiscalYear::class, 'id')],
            'payment_method_id' => ['nullable', 'integer', Rule::exists(PaymentMethod::class, 'id')],
            'payment_date' => ['sometimes', 'date'],
            'payment_type' => ['nullable', 'string', Rule::in(['cash', 'card', 'cheque', 'bank', 'online', 'mobile', 'wallet', 'other'])],
            'amount' => ['sometimes', 'integer', 'min:1'],
            'tender_amount' => ['nullable', 'integer', 'min:0'],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
