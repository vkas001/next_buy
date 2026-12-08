<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Validation + protection rules for payment methods.
 */
class PaymentMethodService
{
    /**
     * @return array<string, mixed>
     */
    public function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:255',
            'code' => [
                'required', 'string', 'max:50',
                Rule::unique(PaymentMethod::class, 'code')->ignore($id),
            ],
            'category' => 'required|in:cash,card,bank,online,credit,other',
            // Model-based rule so it resolves on the company connection.
            'company_account_id' => ['nullable', 'integer', Rule::exists(CompanyAccount::class, 'id')],
            'is_active' => 'boolean',
        ];
    }

    public function isProtected(Model $row): bool
    {
        return (bool) $row->getAttribute('is_system');
    }
}
