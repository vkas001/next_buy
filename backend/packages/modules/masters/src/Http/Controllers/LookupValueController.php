<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Masters\Http\Resources\LookupValueResource;
use Ibiz\Modules\Masters\Models\LookupValue;
use Ibiz\Modules\Masters\Services\LookupValueService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class LookupValueController extends ModuleCrudController
{
    protected string $model = LookupValue::class;

    protected string $resource = LookupValueResource::class;

    protected string $label = 'Lookup value';

    /** @var array<int, string> */
    protected array $searchable = ['group_key', 'label', 'value'];

    /** lookup_values has no `name` column. */
    protected array $orderBy = ['group_key', 'sort_order', 'label'];

    public function __construct(protected LookupValueService $lookupValueService) {}

    protected function applyFilters(Request $request, Builder $query): void
    {
        $this->lookupValueService->applyFilters($request, $query);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return $this->lookupValueService->rules($id);
    }

    protected function isProtected(Model $row): bool
    {
        return $this->lookupValueService->isProtected($row);
    }
}
