<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockTransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fiscal_year_id' => $this->fiscal_year_id,
            'from_branch_id' => $this->from_branch_id,
            'to_branch_id' => $this->to_branch_id,
            'transfer_no' => $this->transfer_no,
            'transfer_date_en' => $this->transfer_date_en?->toDateString(),
            'transfer_date_np' => $this->transfer_date_np,
            'status' => $this->status,
            'narration' => $this->narration,
            'created_by' => $this->created_by,
            'approved_by' => $this->approved_by,
            'posted_at' => $this->posted_at,
            'cancelled_at' => $this->cancelled_at,
            'cancellation_reason' => $this->cancellation_reason,
            'from_branch' => $this->whenLoaded('fromBranch'),
            'to_branch' => $this->whenLoaded('toBranch'),
            'items' => StockTransferItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
