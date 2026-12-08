<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BankReconciliationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'company_account_id' => (int) $this->company_account_id,
            'bank_account_id' => $this->bank_account_id === null ? null : (int) $this->bank_account_id,
            'statement_start_date' => $this->statement_start_date?->toDateString(),
            'statement_end_date' => $this->statement_end_date?->toDateString(),
            'opening_balance' => (int) $this->opening_balance,
            'closing_balance' => (int) $this->closing_balance,
            'status' => $this->status,
            'notes' => $this->notes,
            'completed_by' => $this->completed_by === null ? null : (int) $this->completed_by,
            'completed_at' => $this->completed_at?->toISOString(),
            'lines' => $this->whenLoaded(
                'lines',
                fn () => BankReconciliationLineResource::collection($this->lines),
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
