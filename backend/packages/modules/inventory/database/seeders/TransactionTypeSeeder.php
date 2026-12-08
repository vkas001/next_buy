<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Stock\StockTransactionType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds the canonical stock transaction-type vocabulary into the ACTIVE
 * company database. Company DBs are isolated per company, so rows are keyed
 * by `code` alone (no company_id column) — the active company comes from
 * config('tenant.company_id') set by CompanyDatabaseManager::seed().
 */
class TransactionTypeSeeder extends Seeder
{
    /**
     * Canonical runtime codes — must cover every
     * StockMovementService::CODE_TO_MOVEMENT lookup key.
     *
     * @var array<int, array{code: string, name: string, movement_type: string}>
     */
    public const TYPES = [
        ['code' => 'opening', 'name' => 'Opening Stock', 'movement_type' => 'in'],
        ['code' => 'purchase_in', 'name' => 'Purchase In', 'movement_type' => 'in'],
        ['code' => 'reverse_purchase_in', 'name' => 'Purchase Receipt Reversal', 'movement_type' => 'out'],
        ['code' => 'sale_out', 'name' => 'Sale Out', 'movement_type' => 'out'],
        ['code' => 'sale_return_in', 'name' => 'Sale Return In', 'movement_type' => 'in'],
        ['code' => 'purchase_return_out', 'name' => 'Purchase Return Out', 'movement_type' => 'out'],
        ['code' => 'transfer_out', 'name' => 'Transfer Out', 'movement_type' => 'out'],
        ['code' => 'transfer_in', 'name' => 'Transfer In', 'movement_type' => 'in'],
        ['code' => 'reverse_transfer_out', 'name' => 'Transfer Out Reversal', 'movement_type' => 'in'],
        ['code' => 'reverse_transfer_in', 'name' => 'Transfer In Reversal', 'movement_type' => 'out'],
        ['code' => 'adjustment_up', 'name' => 'Adjustment Up', 'movement_type' => 'in'],
        ['code' => 'adjustment_down', 'name' => 'Adjustment Down', 'movement_type' => 'out'],
        ['code' => 'damage', 'name' => 'Damage', 'movement_type' => 'out'],
        ['code' => 'production_in', 'name' => 'Production In', 'movement_type' => 'in'],
        ['code' => 'production_out', 'name' => 'Production Out', 'movement_type' => 'out'],
    ];

    public function run(): void
    {
        if (! Schema::hasTable('stock_transaction_types')) {
            return;
        }

        foreach (self::TYPES as $type) {
            StockTransactionType::query()->updateOrCreate(
                ['code' => $type['code']],
                [
                    'name' => $type['name'],
                    'movement_type' => $type['movement_type'],
                    'affects_valuation' => true,
                    'affects_accounting' => true,
                ]
            );
        }
    }
}
