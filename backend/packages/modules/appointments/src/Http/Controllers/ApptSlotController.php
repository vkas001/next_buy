<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Appointments\Http\Resources\ApptSlotResource;
use Ibiz\Modules\Appointments\Models\ApptDepartment;
use Ibiz\Modules\Appointments\Models\ApptResource;
use Ibiz\Modules\Appointments\Models\ApptSlot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApptSlotController extends ModuleCrudController
{
    protected string $model = ApptSlot::class;

    protected string $resource = ApptSlotResource::class;

    protected string $label = 'Slot';

    /** @var array<int, string> */
    protected array $searchable = [];

    /** @var array<int, string> */
    protected array $orderBy = ['day_of_week', 'start_time'];

    protected bool $supportsActiveFilter = true;

    private const TIME = 'regex:/^\d{2}:\d{2}(:\d{2})?$/';

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('resource_id')) {
            $query->where('resource_id', (int) $request->input('resource_id'));
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', (int) $request->input('department_id'));
        }

        if ($request->filled('day_of_week')) {
            $query->where('day_of_week', (int) $request->input('day_of_week'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'resource_id' => ['nullable', 'integer', Rule::exists(ApptResource::class, 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists(ApptDepartment::class, 'id')],
            'day_of_week' => ['required', 'integer', 'between:0,6'],
            'start_time' => ['required', self::TIME],
            'end_time' => ['required', self::TIME],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'is_active' => ['boolean'],
        ];
    }
}
