<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Services;

use Ibiz\Modules\Pharmacy\Models\PharmBatch;
use Ibiz\Modules\Pharmacy\Models\PharmDispense;
use Ibiz\Modules\Pharmacy\Models\PharmDispenseLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pharmacy stock + dispensing workflows.
 *
 * Quantities are decimal(19,3); all arithmetic is done in integer mill-units
 * (quantity × 1000) so FEFO allocation never drifts. Money is integer minor
 * units and is always recomputed by the server.
 *
 * FEFO: the earliest-expiry active batch with stock is consumed first; when a
 * line spans batches it is split into additional lines so every unit is
 * batch-tagged. Every write runs inside a transaction and locks the batches it
 * touches.
 */
class PharmacyService
{
    /**
     * Receive stock into an existing batch.
     */
    public function receiveStock(PharmBatch $batch, float $quantity, ?int $costMinor = null, ?int $mrpMinor = null): PharmBatch
    {
        $milli = $this->toMilli($quantity);

        if ($milli <= 0) {
            throw ValidationException::withMessages([
                'quantity' => ['The received quantity must be greater than zero.'],
            ]);
        }

        return DB::transaction(function () use ($batch, $milli, $costMinor, $mrpMinor): PharmBatch {
            /** @var PharmBatch $locked */
            $locked = PharmBatch::query()->lockForUpdate()->findOrFail($batch->getKey());

            $locked->quantity_received = $this->fromMilli($this->toMilli((string) $locked->quantity_received) + $milli);
            $locked->quantity_on_hand = $this->fromMilli($this->toMilli((string) $locked->quantity_on_hand) + $milli);

            if ($locked->status === PharmBatch::STATUS_DEPLETED) {
                $locked->status = PharmBatch::STATUS_ACTIVE;
            }

            if ($costMinor !== null) {
                $locked->cost_minor = $costMinor;
            }

            if ($mrpMinor !== null) {
                $locked->mrp_minor = $mrpMinor;
            }

            $locked->save();

            return $locked;
        });
    }

    /**
     * Create a draft dispense, recomputing every line amount and the total.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): PharmDispense
    {
        return DB::transaction(function () use ($data): PharmDispense {
            $dispense = PharmDispense::query()->create([
                'patient_party_profile_id' => $data['patient_party_profile_id'] ?? null,
                'dispense_no' => $this->nextDispenseNo(),
                'status' => PharmDispense::STATUS_DRAFT,
                'total_minor' => 0,
            ]);

            foreach ($data['lines'] as $line) {
                $quantity = $this->fromMilli($this->toMilli($line['quantity']));
                $unitPriceMinor = (int) $line['unit_price_minor'];

                $dispense->lines()->create([
                    'drug_id' => (int) $line['drug_id'],
                    'batch_id' => isset($line['batch_id']) ? (int) $line['batch_id'] : null,
                    'quantity' => $quantity,
                    'unit_price_minor' => $unitPriceMinor,
                    'amount_minor' => $this->amountMinor($quantity, $unitPriceMinor),
                ]);
            }

            $dispense->total_minor = (int) $dispense->lines()->sum('amount_minor');
            $dispense->save();

            return $dispense->load('lines');
        });
    }

    /**
     * Dispense a draft: allocate every line FEFO, decrement stock and stamp it
     * as dispensed. Idempotent for an already-dispensed record.
     */
    public function dispense(PharmDispense $dispense): PharmDispense
    {
        if ($dispense->status === PharmDispense::STATUS_DISPENSED) {
            return $dispense->load('lines');
        }

        if ($dispense->status !== PharmDispense::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => ['Only a draft dispense can be dispensed.'],
            ]);
        }

        return DB::transaction(function () use ($dispense): PharmDispense {
            $dispense->load('lines');

            $extraLines = [];

            foreach ($dispense->lines as $line) {
                $allocations = $this->allocate((int) $line->drug_id, (string) $line->quantity);

                /** @var array{batch_id: int, quantity: string} $first */
                $first = array_shift($allocations);

                $line->forceFill([
                    'batch_id' => $first['batch_id'],
                    'quantity' => $first['quantity'],
                    'amount_minor' => $this->amountMinor($first['quantity'], (int) $line->unit_price_minor),
                ])->save();

                foreach ($allocations as $allocation) {
                    $extraLines[] = [
                        'dispense_id' => $line->dispense_id,
                        'drug_id' => (int) $line->drug_id,
                        'batch_id' => $allocation['batch_id'],
                        'quantity' => $allocation['quantity'],
                        'unit_price_minor' => (int) $line->unit_price_minor,
                        'amount_minor' => $this->amountMinor($allocation['quantity'], (int) $line->unit_price_minor),
                    ];
                }
            }

            foreach ($extraLines as $attributes) {
                $dispense->lines()->create($attributes);
            }

            $dispense->forceFill([
                'status' => PharmDispense::STATUS_DISPENSED,
                'dispensed_at' => now(),
                'total_minor' => (int) $dispense->lines()->sum('amount_minor'),
            ])->save();

            return $dispense->load('lines');
        });
    }

    /**
     * Return a dispensed record: restore every batch-tagged line's stock.
     * Idempotent for an already-returned record.
     */
    public function returnDispense(PharmDispense $dispense): PharmDispense
    {
        if ($dispense->status === PharmDispense::STATUS_RETURNED) {
            return $dispense->load('lines');
        }

        if ($dispense->status !== PharmDispense::STATUS_DISPENSED) {
            throw ValidationException::withMessages([
                'status' => ['Only a dispensed record can be returned.'],
            ]);
        }

        return DB::transaction(function () use ($dispense): PharmDispense {
            $dispense->load('lines');

            foreach ($dispense->lines as $line) {
                if ($line->batch_id === null) {
                    continue;
                }

                /** @var PharmBatch|null $batch */
                $batch = PharmBatch::query()->lockForUpdate()->find($line->batch_id);

                if ($batch === null) {
                    continue;
                }

                $restored = $this->toMilli((string) $batch->quantity_on_hand)
                    + $this->toMilli((string) $line->quantity);

                $batch->quantity_on_hand = $this->fromMilli($restored);

                if ($batch->status === PharmBatch::STATUS_DEPLETED) {
                    $batch->status = PharmBatch::STATUS_ACTIVE;
                }

                $batch->save();
            }

            $dispense->forceFill(['status' => PharmDispense::STATUS_RETURNED])->save();

            return $dispense->load('lines');
        });
    }

    /**
     * Allocate a quantity across active batches, earliest expiry first.
     *
     * @return array<int, array{batch_id: int, quantity: string}>
     */
    private function allocate(int $drugId, string $quantity): array
    {
        $remaining = $this->toMilli($quantity);

        if ($remaining <= 0) {
            throw ValidationException::withMessages([
                'lines' => ['Dispense quantities must be greater than zero.'],
            ]);
        }

        $batches = PharmBatch::query()
            ->where('drug_id', $drugId)
            ->available()
            ->orderByRaw('expiry_date IS NULL')
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // Verify total availability BEFORE mutating anything, so a shortage
        // leaves every batch untouched (independent of transaction rollback).
        $availableTotal = 0;
        foreach ($batches as $batch) {
            $availableTotal += max(0, $this->toMilli((string) $batch->quantity_on_hand));
        }

        if ($availableTotal < $remaining) {
            throw ValidationException::withMessages([
                'lines' => ["Insufficient stock for drug [{$drugId}]."],
            ]);
        }

        $allocations = [];

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $available = $this->toMilli((string) $batch->quantity_on_hand);

            if ($available <= 0) {
                continue;
            }

            $take = min($available, $remaining);

            $batch->quantity_on_hand = $this->fromMilli($available - $take);

            if ($available - $take <= 0) {
                $batch->status = PharmBatch::STATUS_DEPLETED;
            }

            $batch->save();

            $allocations[] = [
                'batch_id' => (int) $batch->id,
                'quantity' => $this->fromMilli($take),
            ];

            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw ValidationException::withMessages([
                'lines' => ["Insufficient stock for drug [{$drugId}]."],
            ]);
        }

        return $allocations;
    }

    /**
     * Batches expiring within the next $withinDays (inclusive) that still hold
     * stock, earliest expiry first — the near-expiry worklist.
     *
     * @return Collection<int, PharmBatch>
     */
    public function expiringBatches(int $withinDays): Collection
    {
        $from = Carbon::now()->startOfDay()->toDateString();
        $to = Carbon::now()->addDays($withinDays)->endOfDay()->toDateString();

        return PharmBatch::query()
            ->with('drug')
            ->whereNotNull('expiry_date')
            ->where('quantity_on_hand', '>', 0)
            ->whereBetween('expiry_date', [$from, $to])
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * The controlled-substance register: every dispensed line for a controlled
     * drug whose parent dispense falls in [$from, $to], joined to the dispense
     * (patient reference) and the drug, chronologically.
     *
     * @return Collection<int, PharmDispenseLine>
     */
    public function controlledRegister(string $from, string $to): Collection
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->endOfDay();

        return PharmDispenseLine::query()
            ->join('pharm_dispenses as d', 'd.id', '=', 'pharm_dispense_lines.dispense_id')
            ->join('pharm_drugs as dr', 'dr.id', '=', 'pharm_dispense_lines.drug_id')
            ->where('dr.is_controlled', true)
            ->whereBetween('d.dispensed_at', [$start, $end])
            ->orderBy('d.dispensed_at')
            ->orderBy('pharm_dispense_lines.id')
            ->get([
                'pharm_dispense_lines.id',
                'pharm_dispense_lines.dispense_id',
                'pharm_dispense_lines.drug_id',
                'pharm_dispense_lines.batch_id',
                'pharm_dispense_lines.quantity',
                'pharm_dispense_lines.unit_price_minor',
                'pharm_dispense_lines.amount_minor',
                'd.patient_party_profile_id',
                'd.dispense_no',
                'd.dispensed_at',
                'dr.name as drug_name',
                'dr.code as drug_code',
            ]);
    }

    private function amountMinor(float|string $quantity, int $unitPriceMinor): int
    {
        return (int) round($this->toMilli($quantity) * $unitPriceMinor / 1000);
    }

    private function toMilli(float|string $quantity): int
    {
        return (int) round(((float) $quantity) * 1000);
    }

    private function fromMilli(int $milli): string
    {
        return number_format($milli / 1000, 3, '.', '');
    }

    private function nextDispenseNo(): string
    {
        $prefix = 'DSP-'.now()->format('Ymd').'-';

        $last = PharmDispense::query()
            ->where('dispense_no', 'like', $prefix.'%')
            ->orderByDesc('dispense_no')
            ->value('dispense_no');

        $sequence = $last !== null ? ((int) substr((string) $last, -5)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
    }
}
