<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * A controlled-substance register row: a dispense line joined to its parent
 * dispense (patient reference + number) and drug. The joined columns are
 * plain attributes on the model, not relations.
 */
class PharmControlledDispenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'dispense_id' => $this->dispense_id,
            'dispense_no' => $this->dispense_no,
            'dispensed_at' => $this->dispensed_at ? Carbon::parse($this->dispensed_at)->toISOString() : null,
            'patient_party_profile_id' => $this->patient_party_profile_id,
            'drug_id' => $this->drug_id,
            'drug_name' => $this->drug_name,
            'drug_code' => $this->drug_code,
            'batch_id' => $this->batch_id,
            'quantity' => $this->quantity,
            'unit_price_minor' => $this->unit_price_minor,
            'amount_minor' => $this->amount_minor,
        ];
    }
}
