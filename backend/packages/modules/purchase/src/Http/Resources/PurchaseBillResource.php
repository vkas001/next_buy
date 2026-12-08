<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Ibiz\Modules\Billing\Models\BillSundry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseBillResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => config('tenant.company_id'),
            'branch_id' => config('tenant.branch_id'),
            'fiscal_year_id' => $this->fiscal_year_id,
            'supplier_id' => $this->supplier_account_id,
            'supplier_account_id' => $this->supplier_account_id,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier === null ? null : [
                'id' => (int) $this->supplier->id,
                'name' => $this->supplier->name,
                'code' => $this->supplier->code,
            ]),
            'purchase_type_id' => $this->purchase_type_id,
            'purchase_type' => $this->whenLoaded('purchaseType', fn () => $this->purchaseType === null ? null : [
                'id' => (int) $this->purchaseType->id,
                'name' => $this->purchaseType->name,
                'code' => $this->purchaseType->code,
            ]),
            'bill_no' => $this->bill_no,
            'supplier_bill_no' => $this->supplier_bill_no,
            'bill_date' => $this->bill_date?->format('Y-m-d'),
            'due_date' => $this->due_date?->format('Y-m-d'),
            'status' => $this->status,
            'currency_id' => $this->currency_id === null ? null : (int) $this->currency_id,
            'currency_code' => $this->currency_code,
            'amount_factor' => (int) ($this->amount_factor ?? 100),
            'calculation_scale' => (int) ($this->calculation_scale ?? 2),
            'posting_scale' => (int) ($this->posting_scale ?? 2),
            'rounding_method' => $this->rounding_method ?? 'half_up',
            'subtotal' => (int) $this->subtotal,
            'discount_total' => (int) $this->discount_total,
            'tax_total' => (int) $this->tax_total,
            'sundry_total' => (int) $this->sundry_total,
            'grand_total' => (int) $this->grand_total,
            'paid_amount' => (int) $this->paid_amount,
            'balance_amount' => (int) $this->balance_amount,
            'notes' => $this->notes,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'posted_at' => $this->posted_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'items' => PurchaseBillItemResource::collection($this->whenLoaded('items')),
            'bill_sundries' => $this->whenLoaded('billSundries', fn () => $this->billSundries
                ->map(fn (BillSundry $sundry): array => [
                    'id' => (int) $sundry->id,
                    'bill_sundry_type_id' => $sundry->bill_sundry_type_id,
                    'label' => $sundry->label,
                    'calc_type' => $sundry->calc_type,
                    'apply_on' => $sundry->apply_on,
                    'nature' => $sundry->nature,
                    'rate' => $sundry->rate,
                    'amount' => (int) $sundry->amount,
                    'affects_tax_summary' => (bool) $sundry->affects_tax_summary,
                    'sort_order' => (int) $sundry->sort_order,
                    'bill_sundry_type' => $sundry->relationLoaded('billSundryType') && $sundry->billSundryType !== null
                        ? [
                            'id' => (int) $sundry->billSundryType->id,
                            'name' => $sundry->billSundryType->name,
                            'code' => $sundry->billSundryType->code ?? null,
                        ]
                        : null,
                ])
                ->values()
                ->all()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
