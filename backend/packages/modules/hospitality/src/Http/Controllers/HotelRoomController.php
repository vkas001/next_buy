<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Hospitality\Http\Resources\HotelRoomResource;
use Ibiz\Modules\Hospitality\Models\HotelRoom;
use Ibiz\Modules\Hospitality\Models\HotelRoomType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HotelRoomController extends ModuleCrudController
{
    protected string $model = HotelRoom::class;

    protected string $resource = HotelRoomResource::class;

    protected string $label = 'Room';

    /** @var array<int, string> */
    protected array $searchable = ['number', 'floor'];

    /** @var array<int, string> */
    protected array $orderBy = ['number'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['roomType'];

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('room_type_id')) {
            $query->where('room_type_id', (int) $request->input('room_type_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('floor')) {
            $query->where('floor', (string) $request->input('floor'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'room_type_id' => ['required', 'integer', Rule::exists(HotelRoomType::class, 'id')],
            'number' => ['required', 'string', 'max:30', Rule::unique(HotelRoom::class, 'number')->ignore($id)],
            'floor' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', Rule::in(HotelRoom::STATUSES)],
            'is_active' => ['boolean'],
        ];
    }
}
