<?php

declare(strict_types=1);

namespace Ibiz\Modules\Expenses\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpClaimLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'description' => $this->description,
            'category' => $this->category,
            'amount_minor' => (int) $this->amount_minor,
            'expense_date' => $this->expense_date?->toDateString(),
            'receipt' => $this->receipt,
        ];
    }
}
