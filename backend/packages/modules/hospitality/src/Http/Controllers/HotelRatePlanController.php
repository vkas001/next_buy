<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Hospitality\Http\Resources\HotelRatePlanResource;
use Ibiz\Modules\Hospitality\Models\HotelRatePlan;
use Ibiz\Modules\Hospitality\Models\HotelRoomType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HotelRatePlanController extends ModuleCrudController
{
    protected string $model = HotelRatePlan::class;

    protected string $resource = HotelRatePlanResource::class;

    protected string $label = 'Rate plan';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['roomType'];

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('room_type_id')) {
            $query->where('room_type_id', (int) $request->input('room_type_id'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'room_type_id' => ['required', 'integer', Rule::exists(HotelRoomType::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'price_minor' => ['nullable', 'integer', 'min:0'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'is_active' => ['boolean'],
        ];
    }
}
