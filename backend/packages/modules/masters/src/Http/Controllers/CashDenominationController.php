<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Masters\Http\Resources\CashDenominationResource;
use Ibiz\Modules\Masters\Models\CashDenomination;
use Ibiz\Modules\Masters\Services\CashDenominationService;
use Illuminate\Database\Eloquent\Model;

class CashDenominationController extends ModuleCrudController
{
    protected string $model = CashDenomination::class;

    protected string $resource = CashDenominationResource::class;

    protected string $label = 'Cash denomination';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** Denominations are listed in their configured display order. */
    protected array $orderBy = ['sort_order'];

    public function __construct(protected CashDenominationService $cashDenominationService) {}

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return $this->cashDenominationService->rules(
            $id,
            request()->integer('currency_id') ?: null,
        );
    }

    protected function isProtected(Model $row): bool
    {
        return $this->cashDenominationService->isProtected($row);
    }
}
