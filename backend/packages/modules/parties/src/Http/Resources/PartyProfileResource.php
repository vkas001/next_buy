<?php

declare(strict_types=1);

namespace Ibiz\Modules\Parties\Http\Resources;

use Ibiz\Modules\Masters\Services\CompanyMoneyPrecision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PartyProfileResource extends JsonResource
{
    /**
     * Money is stored as integer minor units (paisa); the client works in
     * major units.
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
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $companyAccount = $this->companyAccount;
        $account = $companyAccount?->account;
        $group = $account?->accountGroup;

        return [
            'id' => $this->id,
            'company_account_id' => $this->company_account_id,
            'party_type' => $this->party_type,
            'is_customer' => (bool) $this->is_customer,
            'is_supplier' => (bool) $this->is_supplier,
            'pan' => $this->pan,
            'vat_number' => $this->vat_number,
            'registration_number' => $this->registration_number,
            'billing_address' => $this->billing_address,
            'shipping_address' => $this->shipping_address,
            'contact_person' => $this->contact_person,
            'mobile' => $this->mobile,
            'credit_limit' => $this->toMajor($this->credit_limit),
            'credit_days' => $this->credit_days,
            'opening_due' => $this->toMajor($this->opening_due),
            'price_level' => $this->price_level,
            'attributes' => $this->attributes ?? [],
            'tax_exempt' => (bool) $this->tax_exempt,
            'is_active' => (bool) $this->is_active,
            'display_name' => $this->display_name,
            'account_name' => $this->account_name,
            'account_code' => $this->account_code,
            'company_account' => $companyAccount ? [
                'id' => $companyAccount->id,
                'account_id' => $companyAccount->account_id,
                'code' => $companyAccount->code,
                'alias' => $companyAccount->alias,
                'is_active' => (bool) $companyAccount->is_active,
            ] : null,
            'account' => $account ? [
                'id' => $account->id,
                'name' => $account->name,
                'code' => $account->code,
                'print_name' => $account->print_name,
                'alias' => $account->alias,
                'account_group_id' => $account->account_group_id,
                'tax_number' => $account->tax_number,
                'is_active' => (bool) $account->is_active,
                'default_balance_type' => $account->default_balance_type,
                'account_group' => $group ? [
                    'id' => $group->id,
                    'name' => $group->name,
                    'group_nature' => $group->group_nature,
                    'normal_balance_type' => $group->normal_balance_type,
                ] : null,
            ] : null,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
