<?php

declare(strict_types=1);

namespace Tests\Unit;

use Database\Seeders\CompanyDatabaseSeeder;
use Ibiz\Modules\Accounting\Database\Seeders\VoucherTypeSeeder;
use Ibiz\Modules\Inventory\Database\Seeders\TransactionTypeSeeder;
use Ibiz\Modules\Masters\Database\Seeders\CashDenominationSeeder;
use Ibiz\Modules\Masters\Database\Seeders\CompanyCurrencySettingSeeder;
use Ibiz\Modules\Masters\Database\Seeders\CurrencySeeder;
use Ibiz\Modules\Masters\Database\Seeders\DocumentTemplateSeeder;
use Ibiz\Modules\Masters\Database\Seeders\LookupValueSeeder;
use Ibiz\Modules\Masters\Database\Seeders\MastersDatabaseSeeder;
use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Ibiz\Modules\Masters\Database\Seeders\PaymentMethodSeeder;
use Ibiz\Modules\Masters\Database\Seeders\TaxCategorySeeder;
use PHPUnit\Framework\TestCase;

/**
 * Guards the masters/company seeder split and entity ownership: the masters
 * reference seeders (currencies, currency settings, tax categories, payment
 * methods, cash denominations, lookups, document templates, document number
 * sequences) run FIRST in MastersDatabaseSeeder and must NOT be duplicated
 * inside CompanyDatabaseSeeder. Stock transaction types are owned by inventory
 * and voucher types by accounting, so they are seeded by CompanyDatabaseSeeder
 * — never by masters.
 */
class MastersSeederSplitTest extends TestCase
{
    private const MASTERS = [
        CurrencySeeder::class,
        CompanyCurrencySettingSeeder::class,
        TaxCategorySeeder::class,
        PaymentMethodSeeder::class,
        CashDenominationSeeder::class,
        LookupValueSeeder::class,
        DocumentTemplateSeeder::class,
        NumberingTypeSeeder::class,
    ];

    /** Runtime contract — keys consumed by StockMovementService::CODE_TO_MOVEMENT. */
    private const RUNTIME_STOCK_CODES = [
        'opening', 'purchase_in', 'sale_out', 'adjustment_up', 'adjustment_down',
        'transfer_out', 'transfer_in', 'production_in', 'production_out', 'damage',
    ];

    public function test_masters_seeder_runs_the_reference_seeders(): void
    {
        $this->assertSame(self::MASTERS, MastersDatabaseSeeder::SEEDERS);
    }

    public function test_company_seeder_does_not_duplicate_any_masters_seeder(): void
    {
        $overlap = array_intersect(CompanyDatabaseSeeder::SEEDERS, MastersDatabaseSeeder::SEEDERS);

        $this->assertSame([], $overlap, 'Company seeders must not re-run masters seeders.');
    }

    public function test_masters_come_before_company_tier_in_provisioning_order(): void
    {
        $combined = array_merge(MastersDatabaseSeeder::SEEDERS, CompanyDatabaseSeeder::SEEDERS);

        $this->assertSame(
            MastersDatabaseSeeder::SEEDERS,
            array_slice($combined, 0, count(MastersDatabaseSeeder::SEEDERS)),
            'Masters must be seeded before any company-tier seeder runs.'
        );
    }

    public function test_company_seeder_owns_inventory_transaction_types_and_accounting_voucher_types(): void
    {
        $this->assertContains(TransactionTypeSeeder::class, CompanyDatabaseSeeder::SEEDERS);
        $this->assertContains(VoucherTypeSeeder::class, CompanyDatabaseSeeder::SEEDERS);

        $this->assertNotContains(TransactionTypeSeeder::class, MastersDatabaseSeeder::SEEDERS);
        $this->assertNotContains(VoucherTypeSeeder::class, MastersDatabaseSeeder::SEEDERS);
    }

    public function test_transaction_type_seeder_covers_every_runtime_movement_code(): void
    {
        $seeded = array_column(TransactionTypeSeeder::TYPES, 'code');

        $missing = array_diff(self::RUNTIME_STOCK_CODES, $seeded);

        $this->assertSame([], $missing, 'StockMovementService codes must be seeded by inventory.');
    }

    public function test_inventory_seeder_no_longer_writes_transaction_types(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/packages/modules/inventory/database/seeders/InventorySeeder.php');

        $this->assertIsString($source);
        $this->assertStringNotContainsString(
            'StockTransactionType',
            $source,
            'Inventory owns stock transaction types via TransactionTypeSeeder (no dual-write drift).'
        );
    }

    public function test_cash_denomination_values_are_unique_and_minor_units(): void
    {
        $values = array_column(CashDenominationSeeder::DENOMINATIONS, 'value');

        // unique(['value','currency_id']) single-currency seed must not collide...
        $this->assertCount(count($values), array_unique($values));
        // ...and the smallest denomination (5 paisa) proves minor-unit storage (R58).
        $this->assertSame(5, min($values));
    }

    public function test_tax_category_seeder_provides_categories_referenced_by_inventory(): void
    {
        $names = array_column(TaxCategorySeeder::CATEGORIES, 'name');

        $this->assertContains('VAT 13%', $names, 'Inventory seeders link items to this tax category name.');
        $this->assertContains('Service VAT', $names, 'ItemGroupSeeder links service groups to this name.');

        $types = array_column(TaxCategorySeeder::CATEGORIES, 'type');
        $this->assertSame([], array_diff($types, ['goods', 'services']), 'type must match the enum.');
    }
}
