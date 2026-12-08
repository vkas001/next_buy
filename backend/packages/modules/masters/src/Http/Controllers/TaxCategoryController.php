<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Masters\Http\Resources\TaxCategoryResource;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Ibiz\Modules\Masters\Services\TaxCategoryService;
use Illuminate\Database\Eloquent\Model;

class TaxCategoryController extends ModuleCrudController
{
    protected string $model = TaxCategory::class;

    protected string $resource = TaxCategoryResource::class;

    protected string $label = 'Tax category';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    public function __construct(protected TaxCategoryService $taxCategoryService) {}

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return $this->taxCategoryService->rules($id);
    }

    protected function isProtected(Model $row): bool
    {
        return $this->taxCategoryService->isProtected($row);
    }
}
