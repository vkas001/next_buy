<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Loyalty\Http\Resources\LoyaltyRewardResource;
use Ibiz\Modules\Loyalty\Models\LoyaltyReward;
use Illuminate\Validation\Rule;

class LoyaltyRewardController extends ModuleCrudController
{
    protected string $model = LoyaltyReward::class;

    protected string $resource = LoyaltyRewardResource::class;

    protected string $label = 'Loyalty reward';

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
            'code' => ['nullable', 'string', 'max:60', Rule::unique(LoyaltyReward::class, 'code')->ignore($id)],
            'points_cost' => ['required', 'integer', 'min:1'],
            'discount_minor' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
