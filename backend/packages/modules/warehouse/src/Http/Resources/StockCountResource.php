<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockCountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $reveal = ! $this->blind || $this->status === 'approved';

        return [
            'id' => $this->id,
            'count_number' => $this->count_number,
            'branch_id' => $this->branch_id,
            'location_id' => $this->location_id,
            'abc_class' => $this->abc_class,
            'blind' => (bool) $this->blind,
            'status' => $this->status,
            'count_date' => $this->count_date?->toDateString(),
            'notes' => $this->notes,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at?->toISOString(),
            'rejected_reason' => $this->rejected_reason,
            'lines' => $this->whenLoaded('lines', function () use ($reveal) {
                $this->lines->each(fn ($line) => $line->setAttribute('reveal_expected', $reveal));

                return StockCountLineResource::collection($this->lines);
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
