<?php

namespace Ibiz\Modules\Masters\Database\Seeders;

use Ibiz\Modules\Masters\Models\CashDenomination;
use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds default cash denominations into the ACTIVE company database. Rows are
 * keyed by `currency_id` + `code` (no company_id column); `value` is stored in
 * scaled units per the R58 money policy.
 */
class CashDenominationSeeder extends Seeder
{
    /** Currency the default denomination set belongs to. */
    public const DEFAULT_CURRENCY_CODE = 'NPR';

    /**
     * @var array<int, array{code: string, name: string, value: int|float, type: string, sort_order: int}>
     */
    public const DENOMINATIONS = [
        ['code' => '1000', 'name' => 'One Thousand Rupees', 'value' => 100000, 'type' => 'note', 'sort_order' => 1],
        ['code' => '500', 'name' => 'Five Hundred Rupees', 'value' => 50000, 'type' => 'note', 'sort_order' => 2],
        ['code' => '100', 'name' => 'One Hundred Rupees', 'value' => 10000, 'type' => 'note', 'sort_order' => 3],
        ['code' => '50', 'name' => 'Fifty Rupees', 'value' => 5000, 'type' => 'note', 'sort_order' => 4],
        ['code' => '20', 'name' => 'Twenty Rupees', 'value' => 2000, 'type' => 'note', 'sort_order' => 5],
        ['code' => '10', 'name' => 'Ten Rupees', 'value' => 1000, 'type' => 'note', 'sort_order' => 6],
        ['code' => '5', 'name' => 'Five Rupees', 'value' => 500, 'type' => 'note', 'sort_order' => 7],
        ['code' => '2', 'name' => 'Two Rupees', 'value' => 200, 'type' => 'coin', 'sort_order' => 8],
        ['code' => '1', 'name' => 'One Rupee', 'value' => 100, 'type' => 'coin', 'sort_order' => 9],
        ['code' => '0.50', 'name' => 'Fifty Paisa', 'value' => 50, 'type' => 'coin', 'sort_order' => 10],
        ['code' => '0.25', 'name' => 'Twenty-Five Paisa', 'value' => 25, 'type' => 'coin', 'sort_order' => 11],
        ['code' => '0.10', 'name' => 'Ten Paisa', 'value' => 10, 'type' => 'coin', 'sort_order' => 12],
        ['code' => '0.05', 'name' => 'Five Paisa', 'value' => 5, 'type' => 'coin', 'sort_order' => 13],
    ];

    public function run(): void
    {
        if (! Schema::hasTable('cash_denominations') || ! Schema::hasTable('currencies')) {
            return;
        }

        $defaultCurrencyId = Currency::query()->where('code', self::DEFAULT_CURRENCY_CODE)->value('id');

        if (! $defaultCurrencyId) {
            return;
        }

        foreach (self::DENOMINATIONS as $denom) {
            CashDenomination::query()->updateOrCreate(
                ['code' => $denom['code'], 'currency_id' => $defaultCurrencyId],
                [
                    'name' => $denom['name'],
                    'value' => $denom['value'],
                    'type' => $denom['type'],
                    'is_active' => true,
                    'sort_order' => $denom['sort_order'],
                ]
            );
        }
    }
}
