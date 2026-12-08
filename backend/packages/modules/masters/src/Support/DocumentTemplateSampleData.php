<?php

namespace Ibiz\Modules\Masters\Support;

use Ibiz\Modules\Masters\Database\Seeders\CashDenominationSeeder;

/**
 * Canonical sample datasets for the document-template designer.
 *
 * Preview and render feed these into templates so an admin editing a template
 * sees a realistic document. Money is stored as signed integer minor units
 * (paisa); every money field also has a pre-formatted `*_text` companion
 * because rendering does not perform currency math — templates that want a
 * formatted figure use `{{ totals.grand_total_text }}`.
 *
 * Top-level `company_name`, `document_number`, `amount_in_words`, … aliases
 * keep the legacy flat placeholders in already-seeded templates resolving.
 */
final class DocumentTemplateSampleData
{
    public const DEFAULT_KEY = 'invoice';

    private const DATE_AD = '2026-09-13';

    private const DATE_BS = '2083-05-28';

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return ['invoice', 'voucher', 'purchase', 'receipt', 'pos', 'report'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function for(string $key): array
    {
        $datasets = self::datasets();

        return $datasets[$key] ?? $datasets[self::DEFAULT_KEY];
    }

    /**
     * Placeholder groups exposed to the template designer.
     *
     * @return list<array{label: string, placeholders: list<array{key: string, label: string}>}>
     */
    public static function placeholderGroups(): array
    {
        return [
            [
                'label' => 'Document',
                'placeholders' => [
                    ['key' => 'document.title', 'label' => 'Document Title'],
                    ['key' => 'document.number', 'label' => 'Document Number'],
                    ['key' => 'document.date', 'label' => 'Date (AD)'],
                    ['key' => 'document.date_bs', 'label' => 'Date (BS)'],
                    ['key' => 'document.status', 'label' => 'Status'],
                ],
            ],
            [
                'label' => 'Company',
                'placeholders' => [
                    ['key' => 'company.name', 'label' => 'Company Name'],
                    ['key' => 'company.address', 'label' => 'Address'],
                    ['key' => 'company.phone', 'label' => 'Phone'],
                    ['key' => 'company.email', 'label' => 'Email'],
                    ['key' => 'company.tax_number', 'label' => 'PAN/VAT No.'],
                    ['key' => 'company.logo', 'label' => 'Logo URL'],
                ],
            ],
            [
                'label' => 'Party',
                'placeholders' => [
                    ['key' => 'party.name', 'label' => 'Party Name'],
                    ['key' => 'party.address', 'label' => 'Address'],
                    ['key' => 'party.pan', 'label' => 'PAN No.'],
                    ['key' => 'party.vat', 'label' => 'VAT No.'],
                    ['key' => 'party.phone', 'label' => 'Phone'],
                ],
            ],
            [
                'label' => 'Items (loop block)',
                'placeholders' => [
                    ['key' => 'sn', 'label' => 'S.N.'],
                    ['key' => 'name', 'label' => 'Item Name'],
                    ['key' => 'description', 'label' => 'Description'],
                    ['key' => 'unit', 'label' => 'Unit'],
                    ['key' => 'qty', 'label' => 'Quantity'],
                    ['key' => 'rate', 'label' => 'Rate (minor units)'],
                    ['key' => 'rate_text', 'label' => 'Rate (formatted)'],
                    ['key' => 'discount', 'label' => 'Discount (minor units)'],
                    ['key' => 'tax', 'label' => 'Tax (minor units)'],
                    ['key' => 'amount', 'label' => 'Amount (minor units)'],
                    ['key' => 'amount_text', 'label' => 'Amount (formatted)'],
                    ['key' => '@index', 'label' => 'Row Index (0-based)'],
                ],
            ],
            [
                'label' => 'Totals',
                'placeholders' => [
                    ['key' => 'totals.subtotal', 'label' => 'Subtotal (minor units)'],
                    ['key' => 'totals.subtotal_text', 'label' => 'Subtotal (formatted)'],
                    ['key' => 'totals.discount', 'label' => 'Discount (minor units)'],
                    ['key' => 'totals.taxable', 'label' => 'Taxable (minor units)'],
                    ['key' => 'totals.vat', 'label' => 'VAT (minor units)'],
                    ['key' => 'totals.tds', 'label' => 'TDS (minor units)'],
                    ['key' => 'totals.grand_total', 'label' => 'Grand Total (minor units)'],
                    ['key' => 'totals.grand_total_text', 'label' => 'Grand Total (formatted)'],
                    ['key' => 'totals.in_words', 'label' => 'Amount in Words'],
                ],
            ],
            [
                'label' => 'Cash Denomination Breakdown',
                'placeholders' => [
                    ['key' => 'totals.cash_breakdown_rows', 'label' => 'Breakdown Rows (loop block)'],
                    ['key' => 'totals.cash_breakdown_in_words', 'label' => 'Breakdown Total in Words'],
                    ['key' => 'totals.cash_breakdown_total_text', 'label' => 'Breakdown Total (formatted)'],
                ],
            ],
            [
                'label' => 'Copy',
                'placeholders' => [
                    ['key' => 'copy.copy_number', 'label' => 'Copy Number'],
                    ['key' => 'copy.copy_type', 'label' => 'Copy Type'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function datasets(): array
    {
        return [
            'invoice' => self::compose(
                title: 'Tax Invoice',
                number: 'INV-2082-000123',
                status: 'Posted',
                party: self::buyer(),
                items: [
                    self::line(1, 'Laptop Stand', 'Aluminium adjustable stand', 'Pcs', 2, 250000, 0),
                    self::line(2, 'Wireless Keyboard', '2.4GHz compact keyboard', 'Pcs', 3, 180000, 5000),
                    self::line(3, 'Delivery Charge', 'Kathmandu valley delivery', 'Service', 1, 50000, 0, 0.0),
                ],
                tds: 0,
                copy: ['copy_number' => 1, 'copy_type' => 'Original'],
            ),
            'voucher' => self::compose(
                title: 'Payment Voucher',
                number: 'PV-2082-000045',
                status: 'Posted',
                party: self::individual('Ram Bahadur Shrestha', 'Baneshwor, Kathmandu', '301234567'),
                items: [
                    self::line(1, 'Office Rent', 'Rent for Bhadra 2083', 'Month', 1, 4500000, 0, 0.0),
                    self::line(2, 'TDS 10%', 'Rent TDS withheld', 'Service', 1, 450000, 0, 0.0),
                ],
                tds: 450000,
                copy: ['copy_number' => 1, 'copy_type' => 'Original'],
            ),
            'purchase' => self::compose(
                title: 'Purchase Bill',
                number: 'PB-2082-000078',
                status: 'Posted',
                party: self::supplier(),
                items: [
                    self::line(1, 'A4 Paper Ream', '75 GSM, 500 sheets', 'Ream', 20, 65000, 2000),
                    self::line(2, 'Toner Cartridge', 'HP 85A compatible', 'Pcs', 5, 320000, 0),
                ],
                tds: 0,
                copy: ['copy_number' => 2, 'copy_type' => 'Duplicate'],
            ),
            'receipt' => self::compose(
                title: 'Payment Receipt',
                number: 'RCPT-2082-000201',
                status: 'Paid',
                party: self::buyer(),
                items: [
                    self::line(1, 'Payment against INV-2082-000123', 'Bank transfer', 'Payment', 1, 1200000, 0, 0.0),
                ],
                tds: 0,
                copy: ['copy_number' => 1, 'copy_type' => 'Original'],
            ),
            'pos' => self::compose(
                title: 'POS Receipt',
                number: 'POS-2082-000987',
                status: 'Completed',
                party: self::individual('Walk-in Customer', 'Kathmandu', ''),
                items: [
                    self::line(1, 'Mineral Water 1L', '', 'Pcs', 2, 6000, 0, 0.13),
                    self::line(2, 'Chocolate Bar', '', 'Pcs', 5, 12000, 0, 0.13),
                ],
                tds: 0,
                copy: ['copy_number' => 1, 'copy_type' => 'Original'],
            ),
            'report' => self::compose(
                title: 'Sales Register',
                number: 'RPT-2082-0001',
                status: 'Generated',
                party: self::individual('All Parties', 'All companies', ''),
                items: [
                    self::line(1, 'Taxable Sales', 'Sales register total', 'Total', 1, 12000000, 0, 0.0),
                    self::line(2, 'VAT Collected', 'Output VAT on sales', 'Total', 1, 1560000, 0, 0.0),
                ],
                tds: 0,
                copy: ['copy_number' => 1, 'copy_type' => 'Original'],
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $party
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $copy
     * @return array<string, mixed>
     */
    private static function compose(
        string $title,
        string $number,
        string $status,
        array $party,
        array $items,
        int $tds,
        array $copy,
    ): array {
        $company = self::company();
        $totals = self::withTotalsText(self::totalsFromItems($items, $tds));

        return array_merge(
            [
                'company' => $company,
                'document' => [
                    'title' => $title,
                    'number' => $number,
                    'date' => self::DATE_AD,
                    'date_bs' => self::DATE_BS,
                    'status' => $status,
                ],
                'party' => $party,
                'items' => $items,
                'totals' => $totals,
                'copy' => $copy,
            ],
            self::legacyAliases($company, $title, $number, $status, $party, $totals, $copy),
        );
    }

    /**
     * @return array<string, string>
     */
    private static function company(): array
    {
        return [
            'name' => 'Himalayan Traders Pvt. Ltd.',
            'address' => 'Lazimpat, Kathmandu, Nepal',
            'phone' => '+977-1-4000000',
            'email' => 'info@himalayantraders.com.np',
            'tax_number' => '601234567',
            'logo' => '',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function buyer(): array
    {
        return self::individual(
            'Everest Enterprises Pvt. Ltd.',
            'Pokhara-8, Kaski, Gandaki',
            '301234567',
        );
    }

    /**
     * @return array<string, string>
     */
    private static function supplier(): array
    {
        return self::individual(
            'Kathmandu Wholesale Suppliers Pvt. Ltd.',
            'Teku, Kathmandu, Bagmati',
            '409876543',
        );
    }

    /**
     * @return array<string, string>
     */
    private static function individual(string $name, string $address, string $pan): array
    {
        return [
            'name' => $name,
            'address' => $address,
            'pan' => $pan,
            'vat' => $pan,
            'phone' => '+977-98-4100000',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(
        int $serial,
        string $name,
        string $description,
        string $unit,
        int $quantity,
        int $rate,
        int $discount = 0,
        float $taxRate = 0.13,
    ): array {
        $taxable = ($quantity * $rate) - $discount;
        $tax = (int) round($taxable * $taxRate);
        $amount = $taxable + $tax;

        return [
            'sn' => $serial,
            'name' => $name,
            'description' => $description,
            'unit' => $unit,
            'qty' => $quantity,
            'rate' => $rate,
            'discount' => $discount,
            'tax' => $tax,
            'amount' => $amount,
            'rate_text' => NumberToWordsNpr::formatMinor($rate),
            'discount_text' => NumberToWordsNpr::formatMinor($discount),
            'tax_text' => NumberToWordsNpr::formatMinor($tax),
            'amount_text' => NumberToWordsNpr::formatMinor($amount),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{subtotal: int, discount: int, taxable: int, vat: int, tds: int, grand_total: int}
     */
    private static function totalsFromItems(array $items, int $tds): array
    {
        $subtotal = 0;
        $discount = 0;
        $vat = 0;

        foreach ($items as $item) {
            $subtotal += ((int) $item['qty']) * ((int) $item['rate']);
            $discount += (int) $item['discount'];
            $vat += (int) $item['tax'];
        }

        $taxable = $subtotal - $discount;

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'taxable' => $taxable,
            'vat' => $vat,
            'tds' => $tds,
            'grand_total' => $taxable + $vat - $tds,
        ];
    }

    /**
     * @param  array{subtotal: int, discount: int, taxable: int, vat: int, tds: int, grand_total: int}  $totals
     * @return array<string, mixed>
     */
    private static function withTotalsText(array $totals): array
    {
        // Cash count for the total using the standard denominations; templates
        // render it via `{{#each totals.cash_breakdown_rows}}`.
        $breakdown = CashDenominationBreakdown::build(
            $totals['grand_total'],
            CashDenominationSeeder::DENOMINATIONS,
        );

        return array_merge($totals, [
            'subtotal_text' => NumberToWordsNpr::formatMinor($totals['subtotal']),
            'discount_text' => NumberToWordsNpr::formatMinor($totals['discount']),
            'taxable_text' => NumberToWordsNpr::formatMinor($totals['taxable']),
            'vat_text' => NumberToWordsNpr::formatMinor($totals['vat']),
            'tds_text' => NumberToWordsNpr::formatMinor($totals['tds']),
            'grand_total_text' => NumberToWordsNpr::formatMinor($totals['grand_total']),
            'in_words' => NumberToWordsNpr::amount($totals['grand_total']),
            'cash_breakdown_rows' => $breakdown['rows'],
            'cash_breakdown_total_text' => $breakdown['total_text'],
            'cash_breakdown_in_words' => $breakdown['total_in_words'],
        ]);
    }

    /**
     * Flat aliases so legacy (non-dotted) placeholders keep rendering.
     *
     * @param  array<string, string>  $company
     * @param  array<string, string>  $party
     * @param  array<string, mixed>  $totals
     * @param  array<string, mixed>  $copy
     * @return array<string, mixed>
     */
    private static function legacyAliases(
        array $company,
        string $title,
        string $number,
        string $status,
        array $party,
        array $totals,
        array $copy,
    ): array {
        return [
            'company_name' => $company['name'],
            'company_address' => $company['address'],
            'company_phone' => $company['phone'],
            'company_email' => $company['email'],
            'company_tax_number' => $company['tax_number'],
            'company_logo' => $company['logo'],
            'document_title' => $title,
            'document_number' => $number,
            'document_date' => self::DATE_AD,
            'document_date_bs' => self::DATE_BS,
            'document_status' => $status,
            'customer_name' => $party['name'],
            'customer_address' => $party['address'],
            'customer_tax_number' => $party['vat'] !== '' ? $party['vat'] : $party['pan'],
            'customer_phone' => $party['phone'],
            'party_name' => $party['name'],
            'copy_number' => $copy['copy_number'],
            'copy_type' => $copy['copy_type'],
            'currency_symbol' => 'Rs.',
            'subtotal' => $totals['subtotal_text'],
            'discount_amount' => $totals['discount_text'],
            'taxable_amount' => $totals['taxable_text'],
            'tax_amount' => $totals['vat_text'],
            'total_amount' => $totals['grand_total_text'],
            'amount_in_words' => $totals['in_words'],
            'cash_breakdown_rows' => $totals['cash_breakdown_rows'],
            'cash_breakdown_in_words' => $totals['cash_breakdown_in_words'],
        ];
    }
}
