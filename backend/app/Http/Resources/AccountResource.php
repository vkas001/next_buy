<?php

namespace App\Http\Resources;

use Ibiz\Modules\Accounting\Models\AccountBalance;
use Ibiz\Modules\Masters\Services\CompanyMoneyPrecision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountResource extends JsonResource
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
        // (explicit calculation_factor, never a hardcoded 100). Kept as a JSON
        // number for API compatibility; all arithmetic stays integer.
        return (float) app(CompanyMoneyPrecision::class)->current()->toDecimal($minor);
    }

    /**
     * Transform the account into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $group = $this->whenLoaded('accountGroup');

        $balances = [];
        if ($this->relationLoaded('companyAccounts')) {
            $companyAccount = $this->companyAccounts->first();
            if ($companyAccount && $companyAccount->relationLoaded('balances')) {
                foreach ($companyAccount->balances as $balance) {
                    /** @var AccountBalance $balance */
                    $balances[] = [
                        'fiscal_year_id' => $balance->fiscal_year_id,
                        'opening_balance' => $this->toMajor($balance->opening_balance),
                        'opening_balance_type' => $balance->opening_balance_type,
                        'previous_year_balance' => $this->toMajor($balance->previous_year_balance),
                        'previous_year_balance_type' => $balance->previous_year_balance_type,
                    ];
                }
            }
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'alias' => $this->alias,
            'account_group_id' => $this->account_group_id,
            'account_group' => $group ? [
                'id' => $group->id,
                'name' => $group->name,
                'code' => $group->code,
                'group_nature' => $group->group_nature,
                'normal_balance_type' => $group->normal_balance_type,
            ] : null,
            'address_line_1' => $this->address_line_1,
            'address_line_2' => $this->address_line_2,
            'tax_number' => $this->tax_number,
            'phone_number' => $this->phone_number,
            'email' => $this->email,
            'website' => $this->website,
            'fax' => $this->fax,
            'contact_person_name' => $this->contact_person_name,
            'contact_person_number' => $this->contact_person_number,
            'tin_number' => $this->tin_number,
            'is_active' => (bool) $this->is_active,
            'default_balance_type' => $this->default_balance_type,
            'notes' => $this->notes,
            'print_name' => $this->print_name,
            'is_system' => (bool) $this->is_system,
            'bank_accounts' => BankAccountResource::collection($this->whenLoaded('bankAccounts')),
            'balances' => $balances,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
