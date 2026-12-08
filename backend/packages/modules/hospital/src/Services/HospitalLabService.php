<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Services;

use Ibiz\Modules\Hospital\Models\HospLabOrder;
use Ibiz\Modules\Hospital\Models\HospLabOrderLine;
use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Laboratory order + result workflow. Order numbers are gapless via masters
 * numbering; line amounts and order totals are recomputed server-side; money is
 * integer minor units.
 */
class HospitalLabService
{
    public function __construct(private readonly DocumentNumberService $numbering) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createOrder(array $data): HospLabOrder
    {
        return DB::connection('company')->transaction(function () use ($data): HospLabOrder {
            $order = HospLabOrder::query()->create([
                'order_no' => $this->numbering->allocate([
                    'numbering_type_key' => 'hospital.lab_order',
                    'document_type' => 'lab_order',
                ]),
                'patient_id' => (int) $data['patient_id'],
                'encounter_id' => $data['encounter_id'] ?? null,
                'ordered_at' => now(),
                'status' => HospLabOrder::STATUS_ORDERED,
                'notes' => $data['notes'] ?? null,
                'total_minor' => 0,
                'ordered_by' => auth()->id(),
            ]);

            foreach ($data['lines'] as $line) {
                $quantity = (float) $line['quantity'];
                $price = (int) $line['price_minor'];

                $order->lines()->create([
                    'lab_test_id' => (int) $line['lab_test_id'],
                    'quantity' => $quantity,
                    'price_minor' => $price,
                    'amount_minor' => (int) round($quantity * $price),
                ]);
            }

            $order->total_minor = (int) $order->lines()->sum('amount_minor');
            $order->save();

            return $order->load('lines.labTest');
        });
    }

    public function setStatus(HospLabOrder $order, string $status): HospLabOrder
    {
        if (! in_array($status, HospLabOrder::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => ["Unknown status [{$status}]."]]);
        }

        if (! $order->canTransitionTo($status)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot move a lab order from [{$order->status}] to [{$status}]."],
            ]);
        }

        if ($order->status !== $status) {
            $order->forceFill(['status' => $status])->save();
        }

        return $order->load('lines.labTest');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordResult(HospLabOrderLine $line, array $data): HospLabOrderLine
    {
        $line->forceFill([
            'result_value' => $data['result_value'] ?? null,
            'result_text' => $data['result_text'] ?? null,
            'result_flag' => $data['result_flag'] ?? null,
            'resulted_at' => now(),
            'resulted_by' => auth()->id(),
        ])->save();

        return $line->load('labTest');
    }
}
