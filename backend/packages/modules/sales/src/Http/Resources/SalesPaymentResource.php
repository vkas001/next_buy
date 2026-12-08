<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Resources;

use Ibiz\Modules\Sales\Models\SalesPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sales_document_id' => $this->sales_document_id,
            'fiscal_year_id' => $this->fiscal_year_id,
            'payment_number' => $this->payment_number,
            'payment_date' => $this->payment_date?->toDateString(),
            'payment_method_id' => $this->payment_method_id,
            'payment_type' => $this->payment_type,
            'payment_status' => $this->payment_status,
            // Money-precision snapshot (R58/R59): frozen when the payment was
            // created so a later currency-setting change never reinterprets it.
            'currency_id' => $this->currency_id === null ? null : (int) $this->currency_id,
            'currency_code' => $this->currency_code,
            'amount_factor' => (int) ($this->amount_factor ?? 100),
            'calculation_scale' => (int) ($this->calculation_scale ?? 2),
            'posting_scale' => (int) ($this->posting_scale ?? 2),
            'rounding_method' => $this->rounding_method ?? 'half_up',
            // Money is integer scaled units (skill R58).
            'amount' => (int) $this->amount,
            'tender_amount' => $this->tender_amount === null ? null : (int) $this->tender_amount,
            'change_due' => $this->change_due === null ? null : (int) $this->change_due,
            'captured_amount' => $this->captured_amount === null ? null : (int) $this->captured_amount,
            'refunded_amount' => (int) $this->refunded_amount,
            'reference_number' => $this->reference_number,
            'notes' => $this->notes,
            'processed_at' => $this->processed_at?->toISOString(),
            'created_by_user_id' => $this->created_by_user_id === null ? null : (int) $this->created_by_user_id,
            'can_edit' => $this->payment_status === SalesPayment::STATUS_PENDING,
            'can_delete' => $this->payment_status === SalesPayment::STATUS_PENDING,
            'can_post' => $this->payment_status === SalesPayment::STATUS_PENDING,
            'can_cancel' => $this->payment_status !== SalesPayment::STATUS_CANCELLED,
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => $this->paymentMethod ? [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
                'code' => $this->paymentMethod->code,
                'category' => $this->paymentMethod->category,
            ] : null),
            'document' => $this->whenLoaded('document', fn () => $this->document ? [
                'id' => $this->document->id,
                'document_number' => $this->document->document_number,
                'total_amount' => (int) $this->document->total_amount,
                'amount_paid' => (int) $this->document->amount_paid,
                'balance_due' => (int) $this->document->balance_due,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
