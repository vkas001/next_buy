<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HospLabOrderLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'lab_test_id' => $this->lab_test_id,
            'quantity' => (float) $this->quantity,
            'price_minor' => (int) $this->price_minor,
            'amount_minor' => (int) $this->amount_minor,
            'result_value' => $this->result_value !== null ? (float) $this->result_value : null,
            'result_text' => $this->result_text,
            'result_flag' => $this->result_flag,
            'resulted_at' => $this->resulted_at?->toISOString(),
            'lab_test' => $this->whenLoaded('labTest', fn () => $this->labTest ? [
                'id' => $this->labTest->id,
                'name' => $this->labTest->name,
                'code' => $this->labTest->code,
                'unit' => $this->labTest->unit,
                'reference_range' => $this->labTest->reference_range,
            ] : null),
        ];
    }
}
