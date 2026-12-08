<?php

declare(strict_types=1);

namespace Ibiz\Modules\Billing\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Billing\Http\Resources\BillingResource;
use Ibiz\Modules\Billing\Models\BillSundryType;

/**
 * Bill sundry type catalogue (reusable templates attached to documents).
 */
class BillSundryTypeController extends ModuleCrudController
{
    protected string $model = BillSundryType::class;

    protected string $resource = BillingResource::class;

    protected string $label = 'Bill sundry type';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'alias'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'name'];

    /** @var array<int, string> */
    protected array $with = ['account'];

    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'alias' => ['nullable', 'string', 'max:255'],
            'calc_type' => ['nullable', 'string', 'max:50'],
            'apply_on' => ['nullable', 'string', 'max:50'],
            'nature' => ['nullable', 'string', 'max:50'],
            // Rates/percentages are NOT money — keep them decimal.
            'default_rate' => ['nullable', 'numeric'],
            'account_id' => ['nullable', 'integer'],
            'affects_tax_summary' => ['boolean'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string'],
        ];
    }
}
