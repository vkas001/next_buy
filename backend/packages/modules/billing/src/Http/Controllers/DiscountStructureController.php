<?php

declare(strict_types=1);

namespace Ibiz\Modules\Billing\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Billing\Http\Resources\BillingResource;
use Ibiz\Modules\Billing\Models\DiscountStructure;

/**
 * Discount structure catalogue (with its quantity/quantity-tier rules).
 */
class DiscountStructureController extends ModuleCrudController
{
    protected string $model = DiscountStructure::class;

    protected string $resource = BillingResource::class;

    protected string $label = 'Discount structure';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'caption', 'alias'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    /** @var array<int, string> */
    protected array $with = ['rules'];

    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'max:50'],
            'discount_on' => ['nullable', 'string', 'max:50'],
            'caption' => ['nullable', 'string', 'max:255'],
            'alias' => ['nullable', 'string', 'max:255'],
            'discount_as' => ['nullable', 'string', 'max:50'],
            'application_type' => ['nullable', 'string', 'max:50'],
            'value' => ['nullable', 'numeric'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string'],
        ];
    }
}
