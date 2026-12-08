<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Database\Seeders\CashDenominationSeeder;
use Ibiz\Modules\Masters\Models\CashDenomination;
use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Validation + seeded-row protection for cash denominations.
 */
class CashDenominationService
{
    /**
     * Denomination codes are unique per currency, not globally, so different
     * currencies can each define their own set (e.g. an NPR "100" and a USD "100").
     *
     * @return array<string, mixed>
     */
    public function rules(?int $id = null, ?int $currencyId = null): array
    {
        $unique = Rule::unique(CashDenomination::class, 'code')->ignore($id);

        if ($currencyId !== null) {
            $unique->where('currency_id', $currencyId);
        }

        return [
            'name' => 'required|string|max:50',
            'code' => [
                'required', 'string', 'max:10',
                $unique,
            ],
            'value' => 'required|integer|min:1',
            'type' => 'required|in:note,coin',
            // Model-based rule so it resolves on the company connection.
            'currency_id' => ['required', 'integer', Rule::exists(Currency::class, 'id')],
            'color' => 'nullable|string|max:20',
            'image_path' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Only the seeded set for its own currency is protected; a user-defined
     * denomination that happens to reuse a seeded code for another currency is
     * freely editable and deletable.
     */
    public function isProtected(Model $row): bool
    {
        if (! in_array(
            (string) $row->getAttribute('code'),
            array_column(CashDenominationSeeder::DENOMINATIONS, 'code'),
            true
        )) {
            return false;
        }

        $seededCurrencyId = Currency::query()
            ->where('code', CashDenominationSeeder::DEFAULT_CURRENCY_CODE)
            ->value('id');

        return $seededCurrencyId !== null
            && (int) $row->getAttribute('currency_id') === (int) $seededCurrencyId;
    }
}
