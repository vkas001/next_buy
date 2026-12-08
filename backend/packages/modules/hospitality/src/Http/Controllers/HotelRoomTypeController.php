<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Hospitality\Http\Resources\HotelRoomTypeResource;
use Ibiz\Modules\Hospitality\Models\HotelRoomType;
use Illuminate\Validation\Rule;

class HotelRoomTypeController extends ModuleCrudController
{
    protected string $model = HotelRoomType::class;

    protected string $resource = HotelRoomTypeResource::class;

    protected string $label = 'Room type';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(HotelRoomType::class, 'code')->ignore($id)],
            'base_rate_minor' => ['nullable', 'integer', 'min:0'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
        ];
    }
}
