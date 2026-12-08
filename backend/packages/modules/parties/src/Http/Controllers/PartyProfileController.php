<?php

declare(strict_types=1);

namespace Ibiz\Modules\Parties\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use App\Models\Company;
use App\Services\Parties\PartyTypeCatalog;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Parties\Http\Resources\PartyProfileResource;
use Ibiz\Modules\Parties\Models\PartyProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier customers/suppliers. A party is attached to the tenant-shared
 * chart of accounts through the per-company bridge (`company_account_id` →
 * `company_accounts`), which is unique — one party per company account.
 */
class PartyProfileController extends ModuleCrudController
{
    protected string $model = PartyProfile::class;

    protected string $resource = PartyProfileResource::class;

    protected string $label = 'Party profile';

    /** @var array<int, string> */
    protected array $searchable = ['party_type', 'pan', 'vat_number', 'registration_number', 'contact_person', 'mobile'];

    /** @var array<int, string> */
    protected array $orderBy = ['party_type'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['companyAccount.account.accountGroup'];

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('is_customer')) {
            $query->where('is_customer', $request->boolean('is_customer'));
        }

        if ($request->filled('is_supplier')) {
            $query->where('is_supplier', $request->boolean('is_supplier'));
        }

        if ($request->filled('company_account_id')) {
            $query->where('company_account_id', (int) $request->input('company_account_id'));
        }
    }

    /**
     * Party type must belong to the active company's category (universal types
     * + the category's own). Category-specific fields are validated against the
     * party-type field config; only configured keys are stored.
     *
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        $category = $this->companyCategory();
        $catalog = app(PartyTypeCatalog::class);

        $allowed = $catalog->allowedKeys($category);
        if ($allowed === []) {
            $allowed = ['customer', 'supplier', 'both'];
        }

        $typeKey = (string) ($this->resolvedPartyType($id) ?? '');

        return array_merge([
            'company_account_id' => [
                'required',
                'integer',
                Rule::exists(CompanyAccount::class, 'id'),
                Rule::unique(PartyProfile::class, 'company_account_id')->ignore($id),
            ],
            'party_type' => [$id === null ? 'required' : 'sometimes', Rule::in($allowed)],
            'attributes' => ['nullable', 'array'],
            'is_customer' => 'boolean',
            'is_supplier' => 'boolean',
            'pan' => 'nullable|string|max:255',
            'vat_number' => 'nullable|string|max:255',
            'registration_number' => 'nullable|string|max:255',
            'billing_address' => 'nullable|string',
            'shipping_address' => 'nullable|string',
            'contact_person' => 'nullable|string|max:255',
            'mobile' => 'nullable|string|max:20',
            // Money is integer minor units (paisa) per the money policy.
            'credit_limit' => 'integer|min:0',
            'credit_days' => 'integer|min:0',
            'opening_due' => 'integer|min:0',
            'price_level' => 'nullable|string|max:255',
            'tax_exempt' => 'boolean',
            'is_active' => 'boolean',
        ], $catalog->attributeRules($category, $typeKey));
    }

    /**
     * The active company's industry category (tenant DB), used to scope the
     * allowed party types and their field config.
     */
    private function companyCategory(): ?string
    {
        $companyId = (int) config('tenant.company_id');

        if (! $companyId) {
            return null;
        }

        return Company::query()->find($companyId)?->category;
    }

    /**
     * The party type being written: the request value when present, otherwise
     * the existing row's type (so partial updates still validate attributes).
     */
    private function resolvedPartyType(?int $id): ?string
    {
        $input = request()->input('party_type');

        if (is_string($input) && $input !== '') {
            return $input;
        }

        if ($id !== null) {
            return PartyProfile::query()->find($id)?->party_type;
        }

        return null;
    }
}
