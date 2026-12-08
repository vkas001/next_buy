<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolHostelRoomResource;
use Ibiz\Modules\School\Models\SchoolHostel;
use Ibiz\Modules\School\Models\SchoolHostelRoom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Hostel rooms. `occupied` is server-maintained and never accepted from the
 * client. UNIQUE(hostel_id, room_no).
 */
class SchoolHostelRoomController extends ModuleCrudController
{
    protected string $model = SchoolHostelRoom::class;

    protected string $resource = SchoolHostelRoomResource::class;

    protected string $label = 'Hostel room';

    /** @var array<int, string> */
    protected array $searchable = ['room_no'];

    /** @var array<int, string> */
    protected array $orderBy = ['hostel_id', 'room_no'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['hostel'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'hostel_id' => ['required', 'integer', Rule::exists(SchoolHostel::class, 'id')],
            'room_no' => ['required', 'string', 'max:60'],
            'capacity' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('hostel_id')) {
            $query->where('hostel_id', (int) $request->input('hostel_id'));
        }
    }
}
