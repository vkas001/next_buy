<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Services;

use Ibiz\Modules\Hospital\Models\HospEncounter;
use Ibiz\Modules\Hospital\Models\HospPrescription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Clinical encounter workflows: open an encounter, append prescriptions, and
 * close it. Everything runs inside a transaction; close is idempotent and a
 * closed encounter rejects new prescriptions.
 *
 * Nothing monetary is computed here — `fee_minor` is copied through as given.
 */
class HospitalService
{
    /**
     * Open a new encounter for a patient.
     *
     * @param  array<string, mixed>  $data
     */
    public function openEncounter(array $data): HospEncounter
    {
        return DB::transaction(function () use ($data): HospEncounter {
            $data['type'] = $data['type'] ?? HospEncounter::TYPE_OPD;
            $data['status'] = HospEncounter::STATUS_OPEN;
            $data['encounter_at'] = $data['encounter_at'] ?? now();

            return HospEncounter::query()->create($data);
        });
    }

    /**
     * Append a prescription to an open encounter.
     *
     * @param  array<string, mixed>  $data
     */
    public function addPrescription(HospEncounter $encounter, array $data): HospPrescription
    {
        if ($encounter->isClosed()) {
            throw ValidationException::withMessages([
                'encounter_id' => ['Prescriptions cannot be added to a closed encounter.'],
            ]);
        }

        return DB::transaction(function () use ($encounter, $data): HospPrescription {
            $data['encounter_id'] = $encounter->id;

            return HospPrescription::query()->create($data);
        });
    }

    /**
     * Close an encounter. Idempotent — closing a closed encounter is a no-op.
     */
    public function closeEncounter(HospEncounter $encounter): HospEncounter
    {
        if ($encounter->isClosed()) {
            return $encounter;
        }

        $encounter->status = HospEncounter::STATUS_CLOSED;
        $encounter->closed_at = now();
        $encounter->save();

        return $encounter;
    }
}
