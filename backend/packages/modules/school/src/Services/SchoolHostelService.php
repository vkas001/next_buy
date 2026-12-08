<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Services;

use Ibiz\Modules\School\Models\SchoolHostelAllocation;
use Ibiz\Modules\School\Models\SchoolHostelRoom;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hostel bed allocation. Allocation is capacity-guarded and the room's
 * `occupied` counter is maintained server-side: a room with `occupied >=
 * capacity` rejects a new bed, and vacating releases one. Both paths run in a
 * transaction with the room row locked so concurrent allocations cannot
 * oversubscribe a room.
 */
class SchoolHostelService
{
    public function allocate(int $studentId, int $roomId, ?string $allocatedOn = null): SchoolHostelAllocation
    {
        return DB::connection('company')->transaction(function () use ($studentId, $roomId, $allocatedOn): SchoolHostelAllocation {
            /** @var SchoolHostelRoom $room */
            $room = SchoolHostelRoom::query()->lockForUpdate()->findOrFail($roomId);

            if (! $room->is_active) {
                throw ValidationException::withMessages(['room_id' => ['The selected room is not active.']]);
            }

            if ((int) $room->occupied >= (int) $room->capacity) {
                throw ValidationException::withMessages(['room_id' => ['The selected room has no free beds.']]);
            }

            $alreadyAllocated = SchoolHostelAllocation::query()
                ->where('student_id', $studentId)
                ->where('room_id', $roomId)
                ->where('is_active', true)
                ->exists();

            if ($alreadyAllocated) {
                throw ValidationException::withMessages(['student_id' => ['The student is already allocated to this room.']]);
            }

            $allocation = SchoolHostelAllocation::query()->create([
                'student_id' => $studentId,
                'room_id' => $roomId,
                'allocated_on' => $allocatedOn ?? now()->toDateString(),
                'vacated_on' => null,
                'is_active' => true,
            ]);

            $room->forceFill(['occupied' => (int) $room->occupied + 1])->save();

            return $allocation->load(['student', 'room']);
        });
    }

    public function vacate(SchoolHostelAllocation $allocation, ?string $vacatedOn = null): SchoolHostelAllocation
    {
        if (! $allocation->is_active) {
            return $allocation->load(['student', 'room']);
        }

        return DB::connection('company')->transaction(function () use ($allocation, $vacatedOn): SchoolHostelAllocation {
            /** @var SchoolHostelRoom $room */
            $room = SchoolHostelRoom::query()->lockForUpdate()->findOrFail($allocation->room_id);

            $allocation->forceFill([
                'vacated_on' => $vacatedOn ?? now()->toDateString(),
                'is_active' => false,
            ])->save();

            $room->forceFill(['occupied' => max(0, (int) $room->occupied - 1)])->save();

            return $allocation->load(['student', 'room']);
        });
    }
}
