<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BankReconciliationLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'bank_reconciliation_id' => (int) $this->bank_reconciliation_id,
            'statement_date' => $this->statement_date?->toDateString(),
            'description' => $this->description,
            'reference' => $this->reference,
            'amount_minor' => (int) $this->amount_minor,
            'company_account_id' => $this->company_account_id === null ? null : (int) $this->company_account_id,
            'voucher_detail_id' => $this->voucher_detail_id === null ? null : (int) $this->voucher_detail_id,
            'match_type' => $this->match_type,
            'matched_at' => $this->matched_at?->toISOString(),
            'is_matched' => $this->voucher_detail_id !== null,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
