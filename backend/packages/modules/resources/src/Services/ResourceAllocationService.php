<?php

declare(strict_types=1);

namespace Ibiz\Modules\Resources\Services;

use Ibiz\Modules\Resources\Models\Resource;
use Ibiz\Modules\Resources\Models\ResourceAllocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Allocation engine: books a resource to a subject for a period and enforces
 * the two shared guards — the resource must be active and bookable, and the
 * period must not exceed the unit's capacity (double-booking guard).
 *
 * "Capacity" is the count of concurrent ACTIVE allocations a unit accepts: a
 * room/bed has capacity 1 (one booking at a time), a shared table may have N.
 * An overlap is `existing.allocated_on < new.released_on` (when the new period
 * ends) AND (`existing.released_on` is null OR `> new.allocated_on`). Adjacent
 * periods do not overlap (strict `<` / `>`).
 *
 * All writes run inside a single company-DB transaction so an allocation and
 * its capacity check are atomic.
 */
class ResourceAllocationService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function allocate(array $data): ResourceAllocation
    {
        return DB::connection('company')->transaction(function () use ($data): ResourceAllocation {
            $resource = Resource::query()->findOrFail($data['resource_id']);

            if (! $resource->is_active) {
                throw ValidationException::withMessages([
                    'resource_id' => ['The selected resource is inactive.'],
                ]);
            }

            if ($resource->status === Resource::STATUS_MAINTENANCE) {
                throw ValidationException::withMessages([
                    'resource_id' => ['The selected resource is under maintenance.'],
                ]);
            }

            $allocatedOn = isset($data['allocated_on']) && $data['allocated_on']
                ? Carbon::parse((string) $data['allocated_on'])
                : now();

            $releasedOn = isset($data['released_on']) && $data['released_on']
                ? Carbon::parse((string) $data['released_on'])
                : null;

            if ($releasedOn !== null && $releasedOn->lessThanOrEqualTo($allocatedOn)) {
                throw ValidationException::withMessages([
                    'released_on' => ['The release time must be after the allocation time.'],
                ]);
            }

            $overlaps = $this->overlappingActiveCount($resource->id, $allocatedOn, $releasedOn);

            if ($overlaps >= (int) $resource->capacity) {
                throw ValidationException::withMessages([
                    'resource_id' => ['The resource is fully booked for the requested period.'],
                ]);
            }

            return ResourceAllocation::query()->create([
                'resource_id' => $resource->id,
                'subject_type' => $data['subject_type'] ?? null,
                'subject_id' => isset($data['subject_id']) ? (string) $data['subject_id'] : null,
                'allocated_on' => $allocatedOn,
                'released_on' => $releasedOn,
                'status' => ResourceAllocation::STATUS_ACTIVE,
                'notes' => $data['notes'] ?? null,
            ]);
        });
    }

    /**
     * Release an active allocation, freeing its slot. Idempotent for an
     * already-released allocation.
     */
    public function release(ResourceAllocation $allocation, ?string $releasedOn = null): ResourceAllocation
    {
        if ($allocation->status === ResourceAllocation::STATUS_RELEASED) {
            return $allocation;
        }

        if ($allocation->status !== ResourceAllocation::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'status' => ["Cannot release an allocation in status [{$allocation->status}]."],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($allocation, $releasedOn): ResourceAllocation {
            $released = $releasedOn ? Carbon::parse($releasedOn) : now();

            // Releasing a booking that has not started yet (e.g. cancelling a
            // future reservation) frees the whole period immediately.
            if ($released->lessThan($allocation->allocated_on)) {
                $released = $allocation->allocated_on->copy();
            }

            $allocation->released_on = $released;
            $allocation->status = ResourceAllocation::STATUS_RELEASED;
            $allocation->save();

            return $allocation->refresh();
        });
    }

    /**
     * Count active allocations whose period overlaps [$start, $end).
     */
    private function overlappingActiveCount(int $resourceId, Carbon $start, ?Carbon $end): int
    {
        return ResourceAllocation::query()
            ->where('resource_id', $resourceId)
            ->where('status', ResourceAllocation::STATUS_ACTIVE)
            ->where(function (Builder $query) use ($start): void {
                $query->whereNull('released_on')->orWhere('released_on', '>', $start);
            })
            ->when($end !== null, fn (Builder $query): Builder => $query->where('allocated_on', '<', $end))
            ->count();
    }
}
