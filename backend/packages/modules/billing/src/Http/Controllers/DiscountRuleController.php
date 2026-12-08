<?php

declare(strict_types=1);

namespace Ibiz\Modules\Billing\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Billing\Http\Resources\BillingResource;
use Ibiz\Modules\Billing\Models\DiscountRule;

/**
 * Quantity-tier rules belonging to a discount structure.
 */
class DiscountRuleController extends ModuleCrudController
{
    protected string $model = DiscountRule::class;

    protected string $resource = BillingResource::class;

    protected string $label = 'Discount rule';

    /** @var array<int, string> */
    protected array $searchable = [];

    /** @var array<int, string> */
    protected array $orderBy = ['discount_structure_id', 'min_quantity'];

    protected bool $supportsActiveFilter = false;

    protected array $with = ['discountStructure'];

    protected function rules(?int $id = null): array
    {
        return [
            'discount_structure_id' => ['required', 'integer'],
            'min_quantity' => ['nullable', 'numeric'],
            'max_quantity' => ['nullable', 'numeric'],
            'discount_value' => ['nullable', 'numeric'],
        ];
    }
}
