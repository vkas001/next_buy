<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolFeeInvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'structure_id' => $this->structure_id,
            'invoice_no' => $this->invoice_no,
            'period' => $this->period,
            'issued_on' => $this->issued_on?->toDateString(),
            'due_on' => $this->due_on?->toDateString(),
            'total_minor' => (int) $this->total_minor,
            'paid_minor' => (int) $this->paid_minor,
            'balance_minor' => max(0, (int) $this->total_minor - (int) $this->paid_minor),
            'status' => $this->status,
            'student' => $this->whenLoaded('student', fn () => $this->student ? [
                'id' => $this->student->id,
                'admission_no' => $this->student->admission_no,
            ] : null),
            'receipts' => SchoolFeeReceiptResource::collection($this->whenLoaded('receipts')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
