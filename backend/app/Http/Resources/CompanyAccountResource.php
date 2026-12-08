<?php

namespace App\Http\Resources;

use Ibiz\Modules\Masters\Services\CompanyMoneyPrecision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyAccountResource extends JsonResource
{
    /**
     * Money is stored as integer minor units (paisa). The frontend renders
     * amounts in major units, so we surface balances divided back to major.
     */
    private function toMajor(?int $minor): ?float
    {
        if ($minor === null) {
            return null;
        }

        // Display-only conversion using the company's configured money precision
        // (explicit calculation_factor, never a hardcoded 100).
        return (float) app(CompanyMoneyPrecision::class)->current()->toDecimal($minor);
    }

    /**
     * Transform the company-account association into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $account = null;

        if ($this->relationLoaded('account') && $this->account !== null) {
            $accountGroup = null;

            if ($this->account->relationLoaded('accountGroup') && $this->account->accountGroup !== null) {
                $group = $this->account->accountGroup;
                $accountGroup = [
                    'id' => $group->id,
                    'name' => $group->name,
                    'group_nature' => $group->group_nature,
                    'normal_balance_type' => $group->normal_balance_type,
                ];
            }

            $account = [
                'id' => $this->account->id,
                'name' => $this->account->name,
                'code' => $this->account->code,
                'alias' => $this->account->alias,
                'account_group_id' => $this->account->account_group_id,
                'is_active' => (bool) $this->account->is_active,
                'default_balance_type' => $this->account->default_balance_type,
                'account_group' => $accountGroup,
            ];
        }

        $balances = [];
        if ($this->relationLoaded('balances')) {
            foreach ($this->balances as $balance) {
                $balances[] = [
                    'id' => $balance->id,
                    'fiscal_year_id' => $balance->fiscal_year_id,
                    'branch_id' => $balance->branch_id,
                    'opening_balance' => $this->toMajor($balance->opening_balance),
                    'opening_balance_type' => $balance->opening_balance_type,
                    'previous_year_balance' => $this->toMajor($balance->previous_year_balance),
                    'previous_year_balance_type' => $balance->previous_year_balance_type,
                ];
            }
        }

        return [
            'id' => $this->id,
            'account_id' => $this->account_id,
            'code' => $this->code,
            'alias' => $this->alias,
            'is_active' => (bool) $this->is_active,
            'notes' => $this->notes,
            'account' => $account,
            'balances' => $balances,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
