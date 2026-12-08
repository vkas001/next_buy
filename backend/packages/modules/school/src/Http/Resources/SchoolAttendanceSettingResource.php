<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolAttendanceSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'mode' => $this->mode,
            'grace_minutes' => (int) $this->grace_minutes,
            'late_after_minutes' => (int) $this->late_after_minutes,
            'half_day_below_minutes' => (int) $this->half_day_below_minutes,
            'min_present_minutes' => (int) $this->min_present_minutes,
            'count_late_as_present' => (bool) $this->count_late_as_present,
            'period_present_fraction' => (float) $this->period_present_fraction,
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
