<?php

namespace App\Support\Sales;

use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Validation\ValidationException;
use Throwable;

class SalesDocumentDefaults
{
    /**
     * Tenant-tier tables this service inspects; every other table is company tier.
     *
     * @var array<int, string>
     */
    private const TENANT_TIER_TABLES = ['accounts', 'account_groups'];

    public function ensureForCompany(int $companyId): void
    {
        if ($companyId <= 0 || ! $this->hasCompanyTable('sales_document_types')) {
            return;
        }

        $this->ensureAccounts($companyId);

        $template = $this->ensureDefaultTemplate($companyId);

        foreach ($this->defaultTypes() as $type) {
            $values = [
                'name' => $type['name'],
                'alias' => $type['alias'],
                'is_default' => $type['code'] === 'invoice',
                'is_system' => true,
                'is_active' => true,
            ];

            if ($template && $this->hasCompanyColumn('sales_document_types', 'document_template_id')) {
                $values['document_template_id'] = $template->id;
            }

            $this->withCompanyContext($companyId, function () use ($type, $values): void {
                SalesDocumentType::withoutTenantScopeForce(function () use ($type, $values): void {
                    SalesDocumentType::withoutGlobalScope('tenant_filter')->updateOrCreate(
                        [
                            'code' => $type['code'],
                        ],
                        $values
                    );
                });
            });
        }
    }

    public function resolveSalesAccountId(int $companyId): int
    {
        $accountId = $this->resolveCompanyAccountId($companyId, [
            'Sales',
            'Local Taxable Sales',
            'Local Non-VAT Sales',
        ]);

        if (! $accountId) {
            throw ValidationException::withMessages([
                'sales_account' => ['Sales posting account is not configured for this company.'],
            ]);
        }

        return $accountId;
    }

    public function resolveOutputVatAccountId(int $companyId): int
    {
        $accountId = $this->resolveCompanyAccountId($companyId, [
            'Output VAT',
            'Output VAT / VAT Payable',
            'VAT Payable to IRD',
        ]);

        if (! $accountId) {
            throw ValidationException::withMessages([
                'output_vat_account' => ['Output VAT account is not configured.'],
            ]);
        }

        return $accountId;
    }

    public function resolveCompanyAccountId(int $companyId, array $names): ?int
    {
        if ($companyId <= 0 || ! $this->hasCompanyTable('company_accounts') || ! $this->hasTenantTable('accounts')) {
            return null;
        }

        $codes = array_values(array_filter(array_map(
            fn (string $name): string => strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '_', $name)),
            $names
        )));

        // accounts is tenant tier and company_accounts is company tier, so the
        // match cannot be a join or a whereHas - the subquery would be executed on
        // the wrong connection. Resolve the candidate account ids first, then
        // narrow the company bridges down to those ids.
        $candidateAccountIds = Account::withoutGlobalScope('tenant_filter')
            ->where('is_active', true)
            ->where(function ($query) use ($names, $codes): void {
                foreach ($names as $name) {
                    $query->orWhere('name', $name)
                        ->orWhere('alias', $name);
                }

                if ($codes !== []) {
                    $query->orWhereIn('code', $codes);
                }
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($candidateAccountIds === []) {
            return null;
        }

        $rows = CompanyAccount::withoutGlobalScope('tenant_filter')
            ->whereIn('account_id', $candidateAccountIds)
            ->where('is_active', true)
            ->with('account')
            ->get();

        foreach ($names as $name) {
            $match = $rows->first(fn (CompanyAccount $companyAccount) => $companyAccount->account?->name === $name);
            if ($match?->account_id) {
                return (int) $match->account_id;
            }
        }

        $first = $rows->first();

        return $first?->account_id ? (int) $first->account_id : null;
    }

    public function resolveTypeId(int $companyId, bool $isPos = false): ?int
    {
        if ($companyId <= 0 || ! $this->hasCompanyTable('sales_document_types')) {
            return null;
        }

        $this->ensureForCompany($companyId);

        $query = SalesDocumentType::withoutGlobalScope('tenant_filter')
            ->where('is_active', true);

        if ($isPos) {
            $posType = (clone $query)
                ->where(function ($q) {
                    $q->where('code', 'pos_receipt')
                        ->orWhere('alias', 'POS')
                        ->orWhere('name', 'like', '%POS%');
                })
                ->orderByRaw("CASE WHEN code = 'pos_receipt' THEN 0 ELSE 1 END")
                ->first();

            if ($posType) {
                return (int) $posType->id;
            }
        }

        $type = (clone $query)->where('code', 'invoice')->first()
            ?? (clone $query)->where('is_default', true)->first()
            ?? $query->orderBy('name')->first();

        return $type ? (int) $type->id : null;
    }

    public function ensureDefaultTemplate(int $companyId): ?DocumentTemplate
    {
        if ($companyId <= 0 || ! $this->hasCompanyTable('document_templates')) {
            return null;
        }

        $existing = DocumentTemplate::withoutGlobalScope('tenant_filter')
            ->where('is_default', true)
            ->first();

        if ($existing) {
            return $existing;
        }

        return $this->withCompanyContext($companyId, function (): DocumentTemplate {
            return DocumentTemplate::withoutTenantScopeForce(function (): DocumentTemplate {
                return DocumentTemplate::withoutGlobalScope('tenant_filter')->create([
                    'name' => 'Default Sales Invoice',
                    'description' => 'Default backend HTML renderer for sales invoices and POS receipts.',
                    'is_default' => true,
                    'config' => $this->defaultTemplateConfig(),
                    'header_template' => $this->defaultHeaderTemplate(),
                    'body_template' => $this->defaultBodyTemplate(),
                    'footer_template' => $this->defaultFooterTemplate(),
                ]);
            });
        });
    }

    private function withCompanyContext(int $companyId, callable $callback): mixed
    {
        $previousCompanyId = config('tenant.company_id');
        config(['tenant.company_id' => $companyId]);

        try {
            return $callback();
        } finally {
            config(['tenant.company_id' => $previousCompanyId]);
        }
    }

    public function ensureAccounts(int $companyId): void
    {
        if ($companyId <= 0 || ! $this->hasTenantTable('accounts') || ! $this->hasCompanyTable('company_accounts')) {
            return;
        }

        $salesAccountNames = [
            'Sales',
            'Local Taxable Sales',
            'Local Non-VAT Sales',
            'Exempt Sales',
            'Zero Rated Sales',
            'Export Sales',
            'Service Sales',
            'Sales Return',
            'Output VAT',
            'Output VAT / VAT Payable',
            'VAT Payable to IRD',
        ];

        foreach ($salesAccountNames as $name) {
            $account = Account::withoutGlobalScope('tenant_filter')
                ->where('name', $name)
                ->where('is_active', true)
                ->first();

            if (! $account) {
                continue;
            }

            $code = $this->hasTenantColumn('accounts', 'code') ? $account->code : null;

            CompanyAccount::withoutGlobalScope('tenant_filter')->updateOrCreate(
                [
                    'account_id' => $account->id,
                ],
                array_filter([
                    'code' => $code,
                    'is_active' => true,
                ])
            );
        }
    }

    /**
     * Schema access has to target the tier that owns the table: the Schema facade
     * resolves against database.default, which is the tenant connection, so a plain
     * hasTable() reports false for every company-tier table.
     */
    private function schemaBuilderFor(string $table): ?SchemaBuilder
    {
        $model = in_array($table, self::TENANT_TIER_TABLES, true)
            ? Account::class
            : CompanyAccount::class;

        return $model::withoutGlobalScope('tenant_filter')->getConnection()->getSchemaBuilder();
    }

    private function hasTenantTable(string $table): bool
    {
        return $this->hasTable($table);
    }

    private function hasCompanyTable(string $table): bool
    {
        return $this->hasTable($table);
    }

    private function hasTenantColumn(string $table, string $column): bool
    {
        return $this->hasColumn($table, $column);
    }

    private function hasCompanyColumn(string $table, string $column): bool
    {
        return $this->hasColumn($table, $column);
    }

    private function hasTable(string $table): bool
    {
        try {
            return (bool) $this->schemaBuilderFor($table)?->hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }

    private function hasColumn(string $table, string $column): bool
    {
        try {
            $builder = $this->schemaBuilderFor($table);

            return $builder !== null && $builder->hasTable($table) && $builder->hasColumn($table, $column);
        } catch (Throwable) {
            return false;
        }
    }

    private function defaultTypes(): array
    {
        return [
            ['name' => 'Quotation', 'code' => 'quotation', 'alias' => 'Quote'],
            ['name' => 'Sales Order', 'code' => 'sales_order', 'alias' => 'SO'],
            ['name' => 'Delivery Challan', 'code' => 'delivery_challan', 'alias' => 'DC'],
            ['name' => 'Invoice', 'code' => 'invoice', 'alias' => 'INV'],
            ['name' => 'Credit Note', 'code' => 'credit_note', 'alias' => 'CN'],
            ['name' => 'POS Receipt', 'code' => 'pos_receipt', 'alias' => 'POS'],
        ];
    }

    private function defaultTemplateConfig(): array
    {
        return [
            'colors' => ['primary' => '#1f2937', 'accent' => '#2563eb'],
            'font' => ['family' => 'Arial, sans-serif'],
            'layout' => [
                'paper_size' => '80mm',
                'orientation' => 'portrait',
                'duplex' => false,
                'margins' => ['top' => 6, 'bottom' => 6, 'left' => 5, 'right' => 5],
            ],
        ];
    }

    private function defaultHeaderTemplate(): string
    {
        return <<<'HTML'
<div class="header">
  <h1>{{company_name}}</h1>
  <div>{{branch_name}}</div>
  <div>{{company_address}}</div>
  <div>{{company_phone}} {{company_email}}</div>
  <div>{{company_tax_number}}</div>
</div>
HTML;
    }

    private function defaultBodyTemplate(): string
    {
        return <<<'HTML'
<div class="document-info">
  <strong>Receipt #:</strong> {{document_number}}<br>
  <strong>Date:</strong> {{document_date}}<br>
  <strong>Customer:</strong> {{customer_name}}<br>
  <strong>Payment:</strong> {{payment_terms}}
</div>

{{items_table}}

<table class="totals">
  <tr><td>Subtotal</td><td class="text-right">{{subtotal}}</td></tr>
  <tr><td>Discount</td><td class="text-right">{{discount_amount}}</td></tr>
  <tr><td>Tax</td><td class="text-right">{{tax_amount}}</td></tr>
  <tr><td>Round Off</td><td class="text-right">{{round_off}}</td></tr>
  <tr class="grand-total"><td>Total</td><td class="text-right">{{total_amount}}</td></tr>
  <tr><td>Paid</td><td class="text-right">{{paid_amount}}</td></tr>
  <tr><td>Balance</td><td class="text-right">{{balance_due}}</td></tr>
</table>

{{payments_table}}

<div class="notes">{{notes}}</div>
HTML;
    }

    private function defaultFooterTemplate(): string
    {
        return <<<'HTML'
<div class="footer">
  Thank you for your business.<br>
  {{copy_type}}
</div>
HTML;
    }
}
