<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Services;

use Ibiz\Modules\Hospital\Models\HospAdmission;
use Ibiz\Modules\Hospital\Models\HospBed;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * In-patient (IPD) admissions: admit to a bed, transfer between beds, and
 * discharge — keeping each bed's live occupancy in sync inside a transaction.
 */
class HospitalWardService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function admit(array $data): HospAdmission
    {
        return DB::connection('company')->transaction(function () use ($data): HospAdmission {
            $bed = null;

            if (! empty($data['bed_id'])) {
                $bed = $this->lockBed((int) $data['bed_id']);

                if ($bed->status !== HospBed::STATUS_AVAILABLE) {
                    throw ValidationException::withMessages(['bed_id' => ['The selected bed is not available.']]);
                }

                $bed->forceFill(['status' => HospBed::STATUS_OCCUPIED])->save();
            }

            $admission = HospAdmission::query()->create([
                'patient_id' => (int) $data['patient_id'],
                'bed_id' => $bed?->id,
                'practitioner_id' => $data['practitioner_id'] ?? null,
                'encounter_id' => $data['encounter_id'] ?? null,
                'admitted_at' => $data['admitted_at'] ?? now(),
                'status' => HospAdmission::STATUS_ADMITTED,
                'diagnosis' => $data['diagnosis'] ?? null,
                'notes' => $data['notes'] ?? null,
                'daily_rate_minor' => $bed ? (int) $bed->daily_rate_minor : (int) ($data['daily_rate_minor'] ?? 0),
                'created_by' => auth()->id(),
            ]);

            return $admission->load(['patient', 'bed']);
        });
    }

    public function transfer(HospAdmission $admission, int $bedId): HospAdmission
    {
        if ($admission->status !== HospAdmission::STATUS_ADMITTED) {
            throw ValidationException::withMessages(['status' => ['Only an active admission can be transferred.']]);
        }

        return DB::connection('company')->transaction(function () use ($admission, $bedId): HospAdmission {
            $bed = $this->lockBed($bedId);

            if ($bed->status !== HospBed::STATUS_AVAILABLE) {
                throw ValidationException::withMessages(['bed_id' => ['The selected bed is not available.']]);
            }

            $this->freeBed($admission->bed_id);
            $bed->forceFill(['status' => HospBed::STATUS_OCCUPIED])->save();

            $admission->forceFill([
                'bed_id' => $bed->id,
                'daily_rate_minor' => (int) $bed->daily_rate_minor,
            ])->save();

            return $admission->load(['patient', 'bed']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function discharge(HospAdmission $admission, array $data = []): HospAdmission
    {
        if ($admission->status !== HospAdmission::STATUS_ADMITTED) {
            throw ValidationException::withMessages(['status' => ['Only an active admission can be discharged.']]);
        }

        return DB::connection('company')->transaction(function () use ($admission, $data): HospAdmission {
            $this->freeBed($admission->bed_id);

            $admission->forceFill([
                'status' => HospAdmission::STATUS_DISCHARGED,
                'discharged_at' => now(),
                'diagnosis' => $data['diagnosis'] ?? $admission->diagnosis,
                'notes' => $data['notes'] ?? $admission->notes,
            ])->save();

            return $admission->load(['patient', 'bed']);
        });
    }

    public function cancel(HospAdmission $admission): HospAdmission
    {
        if ($admission->status !== HospAdmission::STATUS_ADMITTED) {
            throw ValidationException::withMessages(['status' => ['Only an active admission can be cancelled.']]);
        }

        return DB::connection('company')->transaction(function () use ($admission): HospAdmission {
            $this->freeBed($admission->bed_id);
            $admission->forceFill(['status' => HospAdmission::STATUS_CANCELLED])->save();

            return $admission->load(['patient', 'bed']);
        });
    }

    private function lockBed(int $bedId): HospBed
    {
        /** @var HospBed $bed */
        $bed = HospBed::query()->lockForUpdate()->findOrFail($bedId);

        return $bed;
    }

    private function freeBed(?int $bedId): void
    {
        if ($bedId === null) {
            return;
        }

        HospBed::query()
            ->whereKey($bedId)
            ->where('status', HospBed::STATUS_OCCUPIED)
            ->update(['status' => HospBed::STATUS_AVAILABLE]);
    }
}
