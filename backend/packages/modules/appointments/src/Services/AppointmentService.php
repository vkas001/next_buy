<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Services;

use App\Models\Company;
use Ibiz\Modules\Appointments\Models\ApptAppointment;
use Ibiz\Modules\Appointments\Models\ApptResource;
use Ibiz\Modules\Appointments\Models\ApptSlot;
use Ibiz\Modules\Appointments\Models\ApptVisitType;
use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Booking lifecycle: availability/conflict checks, gapless numbering, and the
 * canonical status machine. All writes run inside a transaction; the status
 * machine is idempotent (a repeated transition is a no-op).
 */
class AppointmentService
{
    public function __construct(private readonly DocumentNumberService $numbering) {}

    /**
     * Create a booking, validating availability and allocating its number.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ApptAppointment
    {
        return DB::transaction(function () use ($data): ApptAppointment {
            $resource = isset($data['resource_id']) && $data['resource_id']
                ? ApptResource::query()->find($data['resource_id'])
                : null;

            $date = (string) ($data['appointment_date'] ?? '');
            $start = $this->normaliseTime((string) ($data['start_time'] ?? ''));
            $end = $this->resolveEndTime($data, $start);

            if (! ($data['allow_overbook'] ?? false)) {
                $this->assertAvailable($resource, $date, $start, $end, $data['slot_id'] ?? null);
            }

            $data['appointment_date'] = $date;
            $data['start_time'] = $start;
            $data['end_time'] = $end;
            $data['appointment_no'] = $this->numbering->allocate($this->numberingContext());
            $data['status'] = $data['status'] ?? ApptAppointment::STATUS_SCHEDULED;
            $data['created_by'] = $data['created_by'] ?? auth()->id();

            return ApptAppointment::query()->create($data);
        });
    }

    /**
     * Sweep active appointments whose date has passed into `no_show`.
     * Returns the number of rows affected. No-show is derived, never hand-flipped.
     */
    public function markNoShows(?string $before = null): int
    {
        $before ??= now()->toDateString();

        return ApptAppointment::query()
            ->whereIn('status', [ApptAppointment::STATUS_SCHEDULED, ApptAppointment::STATUS_CONFIRMED])
            ->where('appointment_date', '<', $before)
            ->update(['status' => ApptAppointment::STATUS_NO_SHOW]);
    }

    /**
     * Per-category numbering: the series + format follow the company's industry
     * (hospitality → R…, gaming_zone → S…, …), defaulting to `A…`.
     *
     * @return array{numbering_type_key: string, series: string, sequence_format: string, document_type: string}
     */
    private function numberingContext(): array
    {
        $prefixes = [
            'hospital' => 'A',
            'hospitality' => 'R',
            'consultancy' => 'C',
            'cafe' => 'T',
            'bar' => 'B',
            'gaming_zone' => 'S',
        ];

        $category = 'default';
        $companyId = config('tenant.company_id');

        if ($companyId) {
            $category = (string) (Company::query()->find($companyId)?->category ?? 'default');
        }

        $prefix = $prefixes[$category] ?? 'A';

        return [
            'numbering_type_key' => 'appointments.appointment',
            'series' => $category,
            'sequence_format' => $prefix.'{YY}{MM}{DD}{NUMBER}',
            'document_type' => 'appointment',
        ];
    }

    /**
     * Move a booking along the canonical lifecycle. Idempotent; illegal moves
     * are rejected.
     */
    public function transition(ApptAppointment $appointment, string $to, ?string $reason = null): ApptAppointment
    {
        if (! in_array($to, ApptAppointment::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => ["Unknown status [{$to}]."]]);
        }

        if (! $appointment->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot move an appointment from [{$appointment->status}] to [{$to}]."],
            ]);
        }

        if ($appointment->status === $to) {
            return $appointment; // idempotent
        }

        $now = now();
        $appointment->status = $to;

        match ($to) {
            ApptAppointment::STATUS_CHECKED_IN => $appointment->checked_in_at = $now,
            ApptAppointment::STATUS_IN_PROGRESS => $appointment->started_at = $now,
            ApptAppointment::STATUS_COMPLETED => $appointment->completed_at = $now,
            ApptAppointment::STATUS_CANCELLED => $appointment->cancelled_at = $now,
            default => null,
        };

        if ($to === ApptAppointment::STATUS_CANCELLED) {
            $appointment->cancelled_reason = $reason;
        }

        $appointment->save();

        return $appointment;
    }

    /**
     * Free/busy windows for a resource (or department) on a date.
     *
     * @return array{date: string, slots: array<int, array<string, mixed>>}
     */
    public function availability(?int $resourceId, string $date, ?int $departmentId = null): array
    {
        $dayOfWeek = Carbon::parse($date)->dayOfWeek;

        $slots = ApptSlot::query()
            ->when($resourceId, fn ($q) => $q->where('resource_id', $resourceId))
            ->when($departmentId && ! $resourceId, fn ($q) => $q->where('department_id', $departmentId))
            ->where('day_of_week', $dayOfWeek)
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get();

        $windows = $slots->map(function (ApptSlot $slot) use ($date, $resourceId): array {
            $query = ApptAppointment::query()
                ->where('appointment_date', $date)
                ->active()
                ->where('start_time', '<', $slot->end_time)
                ->where(function ($q) use ($slot): void {
                    $q->where('end_time', '>', $slot->start_time)
                        ->orWhereNull('end_time');
                });

            if ($resourceId) {
                $query->where('resource_id', $resourceId);
            } elseif ($slot->department_id) {
                $query->where('department_id', $slot->department_id);
            }

            $booked = $query->count();

            return [
                'slot_id' => $slot->id,
                'start_time' => $slot->start_time,
                'end_time' => $slot->end_time,
                'capacity' => $slot->capacity,
                'booked' => $booked,
                'available' => max(0, $slot->capacity - $booked),
            ];
        })->all();

        return ['date' => $date, 'slots' => $windows];
    }

    /**
     * Reject a booking for a single-capacity resource that overlaps, or a slot
     * whose capacity is full.
     */
    private function assertAvailable(?ApptResource $resource, string $date, string $start, ?string $end, int|string|null $slotId): void
    {
        if (trim($date) === '') {
            throw ValidationException::withMessages(['appointment_date' => ['An appointment date is required.']]);
        }

        // An open-ended booking is treated as a point in time at its start.
        $end = $end ?? $start;

        $capacity = $resource ? max(1, (int) $resource->capacity) : 1;
        $conflicts = 0;

        if ($resource) {
            $conflicts = ApptAppointment::query()
                ->where('appointment_date', $date)
                ->where('resource_id', $resource->id)
                ->active()
                ->where('start_time', '<', $end)
                ->where(function ($q) use ($start): void {
                    $q->where('end_time', '>', $start)->orWhereNull('end_time');
                })
                ->count();
        }

        if ($slotId) {
            $slot = ApptSlot::query()->find($slotId);
            if ($slot) {
                $capacity = min($capacity, max(1, (int) $slot->capacity));
            }
        }

        if ($conflicts >= $capacity) {
            throw ValidationException::withMessages([
                'resource_id' => ['The selected resource is already booked for that time.'],
            ]);
        }
    }

    /**
     * Derive the end time from the visit type's duration when the request omits one.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveEndTime(array $data, string $start): ?string
    {
        if (! empty($data['end_time'])) {
            return $this->normaliseTime((string) $data['end_time']);
        }

        $duration = null;
        if (! empty($data['visit_type_id'])) {
            $duration = ApptVisitType::query()
                ->whereKey($data['visit_type_id'])
                ->value('duration_minutes');
        }

        if (! $duration || trim($start) === '') {
            return null;
        }

        return Carbon::parse($start)->addMinutes((int) $duration)->format('H:i:s');
    }

    private function normaliseTime(string $time): string
    {
        return Carbon::parse($time)->format('H:i:s');
    }
}
