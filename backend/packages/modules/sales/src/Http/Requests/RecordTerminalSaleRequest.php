<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Ibiz\Modules\Masters\Models\PaymentMethod;
use Illuminate\Validation\Rule;

/**
 * POS sale = the existing sales-document create payload plus terminal payment
 * capture. Document totals/number/status stay server-owned (skill D6); the
 * `change_due` is recomputed server-side by SalesPaymentService.
 */
class RecordTerminalSaleRequest extends StoreSalesDocumentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'payment_type' => ['required', 'string', Rule::in(['cash', 'card', 'cheque', 'online', 'bank', 'credit'])],
            'amount' => ['required', 'integer', 'min:1'],
            'payment_method_id' => ['nullable', 'integer', Rule::exists(PaymentMethod::class, 'id')],
            'tender_amount' => ['nullable', 'integer', 'min:0'],
            'reference_number' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
