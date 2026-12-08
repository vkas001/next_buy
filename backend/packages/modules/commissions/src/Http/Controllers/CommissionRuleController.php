<?php

declare(strict_types=1);

namespace Ibiz\Modules\Commissions\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Commissions\Http\Resources\CommissionRuleResource;
use Ibiz\Modules\Commissions\Models\CommissionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommissionRuleController extends ModuleCrudController
{
    protected string $model = CommissionRule::class;

    protected string $resource = CommissionRuleResource::class;

    protected string $label = 'Commission rule';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('commission_type')) {
            $query->where('commission_type', (string) $request->input('commission_type'));
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->input('employee_id'));
        }

        if ($request->filled('item_group_id')) {
            $query->where('item_group_id', (int) $request->input('item_group_id'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // A rule targets exactly one of employee / role / item category, or
            // none for a global fallback.
            'employee_id' => ['nullable', 'integer', 'min:1', $this->exclusiveTarget()],
            'role_id' => ['nullable', 'integer', 'min:1', $this->exclusiveTarget()],
            'item_group_id' => ['nullable', 'integer', 'min:1', $this->exclusiveTarget()],
            'commission_type' => ['required', Rule::in(CommissionRule::TYPES)],
            'rate_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'flat_minor' => ['nullable', 'integer', 'min:0'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'priority' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * A rule may target at most one of employee / role / item category. Each
     * target field rejects itself when either of the other two is supplied.
     */
    private function exclusiveTarget(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null) {
                return;
            }

            foreach (array_diff(['employee_id', 'role_id', 'item_group_id'], [$attribute]) as $other) {
                if (request()->filled($other)) {
                    $fail('A commission rule may target only one of employee, role or item category.');

                    return;
                }
            }
        };
    }
}
