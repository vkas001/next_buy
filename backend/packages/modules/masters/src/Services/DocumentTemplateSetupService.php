<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;

class DocumentTemplateSetupService
{
    /**
     * Document templates, sales document types and voucher types are company-tier
     * models, so their writes belong to the company database.
     *
     * DB::transaction() would open the transaction on the default (tenant)
     * connection and leave these rows outside it.
     */
    private function companyConnection(): ConnectionInterface
    {
        return DocumentTemplate::withoutGlobalScope('tenant_filter')->getConnection();
    }

    const SALES_TEMPLATES = [
        'payment_receipt' => [
            'name' => 'Payment Receipt',
            'code_match' => 'payment_receipt',
        ],
        'credit_note' => [
            'name' => 'Sales Credit Note',
            'code_match' => 'credit_note',
            'replace_generated_invoice' => true,
        ],
        'debit_note' => [
            'name' => 'Sales Debit Note',
            'code_match' => 'debit_note',
            'replace_generated_invoice' => true,
        ],
        'manjushree_invoice' => [
            'name' => 'Manjushree Polyclinic A5',
            'code_match' => 'invoice',
            'replace_generated_invoice' => true,
        ],
        'purchase_return_debit_note' => [
            'name' => 'Purchase Return — Debit Note — Formal English',
            'code_match' => 'debit_note',
        ],
    ];

    const VOUCHER_TEMPLATES = [
        'sales_voucher' => [
            'name' => 'Sales Voucher',
            'code_match' => 'SV',
        ],
        'credit_note' => [
            'name' => 'Credit Note',
            'code_match' => 'CN',
        ],
        'sales_return' => [
            'name' => 'Sales Return',
            'code_match' => 'SR',
        ],
        'journal_voucher' => [
            'name' => 'Journal Voucher',
            'code_match' => 'JV',
        ],
    ];

    public function ensureDefaultTemplatesForCompany(): array
    {
        return $this->companyConnection()->transaction(function (): array {
            $created = [];
            $updated = [];

            $templates = $this->templatesForCompany()->get();
            $usableDefaults = $templates->filter(fn (DocumentTemplate $template) => $this->isUsable($template) && $template->is_default);

            if ($usableDefaults->isEmpty()) {
                $firstUsable = $templates->first(fn (DocumentTemplate $template) => $this->isUsable($template));

                if ($firstUsable) {
                    DocumentTemplate::withoutGlobalScope('tenant_filter')
                        ->whereKeyNot($firstUsable->id)
                        ->update(['is_default' => false]);

                    if (! $firstUsable->is_default) {
                        $firstUsable->forceFill(['is_default' => true])->save();
                        $updated[] = $firstUsable->fresh();
                    }
                } else {
                    DocumentTemplate::withoutGlobalScope('tenant_filter')
                        ->update(['is_default' => false]);

                    $template = DocumentTemplate::query()->create($this->defaultSalesInvoicePayload());
                    $created[] = $template;
                }
            }

            $defaultTemplate = $this->usableDefaultForCompany();
            if ($defaultTemplate) {
                $updated = array_merge($updated, $this->attachToDefaultSalesTypes($defaultTemplate->id));
            }

            return [
                'created' => collect($created)->map->fresh()->values(),
                'updated' => collect($updated)->filter()->map(fn ($model) => method_exists($model, 'fresh') ? $model->fresh() : $model)->values(),
                'templates' => $this->templatesForCompany()->orderByDesc('is_default')->orderBy('name')->get(),
            ];
        });
    }

    public function ensureDefaultVoucherTemplatesForCompany(): array
    {
        return $this->companyConnection()->transaction(function (): array {
            $created = [];
            $linked = [];

            foreach (self::VOUCHER_TEMPLATES as $key => $config) {
                $template = DocumentTemplate::withoutGlobalScope('tenant_filter')
                    ->where('name', $config['name'])
                    ->first();

                if (! $template) {
                    $template = DocumentTemplate::query()->create(
                        $this->voucherTemplatePayload($key, $config['name'])
                    );
                    $created[] = $template;
                }

                $voucherType = VoucherType::withoutGlobalScope('tenant_filter')
                    ->where('code', $config['code_match'])
                    ->whereNull('document_template_id')
                    ->first();

                if ($voucherType) {
                    $voucherType->forceFill(['document_template_id' => $template->id])->save();
                    $linked[] = $voucherType;
                }
            }

            return [
                'created' => collect($created)->map->fresh()->values(),
                'linked' => collect($linked)->map->fresh()->values(),
            ];
        });
    }

    public function ensureDefaultSalesTemplatesForCompany(): array
    {
        return $this->companyConnection()->transaction(function (): array {
            $created = [];
            $linked = [];

            foreach (self::SALES_TEMPLATES as $key => $config) {
                $template = DocumentTemplate::withoutGlobalScope('tenant_filter')
                    ->where('name', $config['name'])
                    ->first();

                if (! $template) {
                    $template = DocumentTemplate::query()->create(
                        $this->salesTemplatePayload($key, $config['name'])
                    );
                    $created[] = $template;
                }

                $type = SalesDocumentType::withoutGlobalScope('tenant_filter')
                    ->where('code', $config['code_match'])
                    ->first();

                if ($type && $this->canAssignSalesTemplate(
                    $type,
                    (bool) ($config['replace_generated_invoice'] ?? false),
                )) {
                    $type->forceFill(['document_template_id' => $template->id])->save();
                    $linked[] = $type;
                }
            }

            return [
                'created' => collect($created)->map->fresh()->values(),
                'linked' => collect($linked)->map->fresh()->values(),
            ];
        });
    }

    private function canAssignSalesTemplate(
        SalesDocumentType $type,
        bool $replaceGeneratedInvoice,
    ): bool {
        if ($type->document_template_id === null) {
            return true;
        }

        if (! $replaceGeneratedInvoice) {
            return false;
        }

        return DocumentTemplate::withoutGlobalScope('tenant_filter')
            ->whereKey($type->document_template_id)
            ->where('name', 'Default Sales Invoice')
            ->whereIn('description', [
                'Default Default Sales Invoice template generated by system seeder.',
                'Default invoice and POS receipt template generated by company setup.',
            ])
            ->exists();
    }

    public function hasUsableTemplateForCompany(): bool
    {
        return $this->usableDefaultForCompany() !== null
            || SalesDocumentType::withoutGlobalScope('tenant_filter')
                ->where('is_active', true)
                ->whereNotNull('document_template_id')
                ->with('documentTemplate')
                ->get()
                ->contains(fn (SalesDocumentType $type) => $type->documentTemplate && $this->isUsable($type->documentTemplate));
    }

    public function usableDefaultForCompany(): ?DocumentTemplate
    {
        return $this->templatesForCompany()
            ->where('is_default', true)
            ->get()
            ->first(fn (DocumentTemplate $template) => $this->isUsable($template));
    }

    public function isUsable(DocumentTemplate $template): bool
    {
        $hasContent = trim((string) $template->header_template) !== ''
            || trim((string) $template->body_template) !== ''
            || trim((string) $template->footer_template) !== '';

        $config = is_array($template->config) ? $template->config : [];
        $hasLayout = ! empty($config['layout']) && is_array($config['layout']);

        return $hasContent || $hasLayout;
    }

    private function templatesForCompany(): Builder
    {
        return DocumentTemplate::withoutGlobalScope('tenant_filter');
    }

    private function attachToDefaultSalesTypes(int $templateId): array
    {
        $updated = [];

        SalesDocumentType::withoutGlobalScope('tenant_filter')
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('is_default', true)
                    ->orWhereIn('code', ['sales_invoice', 'pos_invoice', 'pos_receipt', 'invoice']);
            })
            ->whereNull('document_template_id')
            ->get()
            ->each(function (SalesDocumentType $type) use ($templateId, &$updated) {
                $type->forceFill(['document_template_id' => $templateId])->save();
                $updated[] = $type;
            });

        return $updated;
    }

    private function voucherTemplatePayload(string $key, string $name): array
    {
        $payload = [
            'name' => $name,
            'description' => "Default {$name} template generated for voucher printing.",
            'is_default' => false,
            'config' => [
                'colors' => ['primary' => '#1f4e79', 'accent' => '#475467'],
                'font' => ['family' => 'Arial, sans-serif'],
                'layout' => [
                    'paper_size' => 'A4',
                    'orientation' => 'portrait',
                    'duplex' => false,
                    'margins' => ['top' => 18, 'bottom' => 18, 'left' => 14, 'right' => 14],
                ],
            ],
            'body_template' => $this->voucherBodyTemplate($key, $name),
        ];

        if ($key !== 'journal_voucher') {
            $payload['header_template'] = $this->voucherHeaderTemplate($key);
        }

        $payload['footer_template'] = $this->voucherFooterTemplate();

        return $payload;
    }

    private function voucherHeaderTemplate(string $key): string
    {
        return <<<'HTML'
<div class="header">
  <h1>{{company_name}}</h1>
  <div>{{company_address}}</div>
  <div>{{company_phone}} {{company_email}}</div>
</div>
HTML;
    }

    private function voucherBodyTemplate(string $key, string $name): string
    {
        $isCnSr = in_array($key, ['credit_note', 'sales_return']);

        return <<<'HTML'
<div class="document-info">
  <h2 style="text-align:center;color:{{primaryColor}};">{{voucher_title}}</h2>
  <table style="width:100%;border:none;margin-bottom:12px;">
    <tr>
      <td style="border:none;padding:2px 4px;width:50%;">
        <strong>Voucher No:</strong> {{voucher_no}}<br>
        <strong>Date:</strong> {{voucher_date_ad}}<br>
        <strong>Fiscal Year:</strong> {{fiscal_year}}<br>
        <strong>Voucher Type:</strong> {{voucher_type}}
      </td>
      <td style="border:none;padding:2px 4px;width:50%;text-align:right;">
        <strong>Reference No:</strong> {{reference_no}}<br>
        <strong>Branch:</strong> {{branch_name}}<br>
      </td>
    </tr>
  </table>
  <div style="margin-bottom:10px;">
    <strong>Narration:</strong> {{narration}}
  </div>
</div>

{{details_table}}

<div style="margin-top:10px;">
  <strong>Amount in words:</strong> {{amount_in_words}}
</div>
HTML;
    }

    private function voucherFooterTemplate(): string
    {
        return <<<'HTML'
<div class="signatures">
  <div class="sig">
    <div>Prepared by</div>
    <div class="line">{{created_by}}</div>
  </div>
  <div class="sig">
    <div>Approved by</div>
    <div class="line">{{approved_by}}</div>
  </div>
</div>
<div class="footer">
  Printed at: {{printed_at}}
</div>
HTML;
    }

    private function salesTemplatePayload(string $key, string $name): array
    {
        if ($key === 'manjushree_invoice') {
            return [
                'name' => $name,
                'description' => 'Manjushree Polyclinic A5 Tax Invoice template with Health Equity Fee layout.',
                'is_default' => false,
                'config' => [
                    'colors' => ['primary' => '#155fa0', 'accent' => '#5c6b80'],
                    'font' => ['family' => 'Arial, "Helvetica Neue", Helvetica, sans-serif'],
                    'layout' => [
                        'paper_size' => 'A5',
                        'orientation' => 'portrait',
                        'duplex' => false,
                        'margins' => ['top' => 8, 'bottom' => 8, 'left' => 6, 'right' => 6],
                    ],
                ],
                'body_template' => $this->salesTemplateBody($key, $name),
            ];
        }

        return [
            'name' => $name,
            'description' => "Default {$name} template generated for sales document printing.",
            'is_default' => false,
            'config' => [
                'colors' => ['primary' => '#1f4e79', 'accent' => '#475467'],
                'font' => ['family' => 'Arial, sans-serif'],
                'layout' => [
                    'paper_size' => 'A4',
                    'orientation' => 'portrait',
                    'duplex' => false,
                    'margins' => ['top' => 18, 'bottom' => 18, 'left' => 14, 'right' => 14],
                ],
            ],
            'body_template' => $this->salesTemplateBody($key, $name),
            'footer_template' => $this->salesTemplateFooter(),
        ];
    }

    private function salesTemplateBody(string $key, string $name): string
    {
        if ($key === 'payment_receipt') {
            return <<<'HTML'
<div class="header">
  <h1>{{company_name}}</h1>
  <div>{{company_address}}</div>
  <div>{{company_phone}} {{company_email}}</div>
</div>

<h2 style="text-align:center;">{{receipt_title}}</h2>

<table style="width:100%;border:none;margin-bottom:12px;">
  <tr>
    <td style="border:none;padding:2px 4px;width:50%;">
      <strong>Document No:</strong> {{document_number}}<br>
      <strong>Reference No:</strong> {{reference_no}}<br>
      <strong>Branch:</strong> {{branch_name}}
    </td>
    <td style="border:none;padding:2px 4px;width:50%;text-align:right;">
      <strong>Date:</strong> {{document_date}}<br>
      <strong>Fiscal Year:</strong> {{fiscal_year}}
    </td>
  </tr>
</table>

<div style="margin-bottom:10px;">
  <strong>Received from:</strong> {{customer_name}}<br>
  <strong>Address:</strong> {{customer_address}}<br>
  <strong>Phone:</strong> {{customer_phone}}
</div>

{{payments_table}}

<div style="margin-top:10px;font-weight:bold;">
  <strong>Total Received:</strong> {{total_paid}}
</div>

<div style="margin-top:6px;">
  <strong>Amount in words:</strong> {{amount_in_words}}
</div>

<table class="cash-breakdown" style="width:100%;font-size:9pt;">
  <thead><tr><th style="text-align:left;">Denomination</th><th style="text-align:right;">Count</th><th style="text-align:right;">Amount</th></tr></thead>
  <tbody>
{{#each totals.cash_breakdown_rows}}
    <tr><td>{{name}}</td><td style="text-align:right;">{{count}}</td><td style="text-align:right;">{{subtotal_text}}</td></tr>
{{/each}}
  </tbody>
</table>
<div style="margin-top:4px;font-size:8pt;"><strong>In words:</strong> {{totals.cash_breakdown_in_words}}</div>

<div style="margin-top:6px;">
  <strong>Narration:</strong> {{narration}}
</div>
HTML;
        }

        if (in_array($key, ['credit_note', 'debit_note'], true)) {
            $title = $key === 'credit_note' ? 'Credit Note' : 'Debit Note';

            return <<<HTML
<div class="header">
  <h1>{{company_name}}</h1>
  <div>{{company_address}}</div>
  <div>{{company_phone}} {{company_email}}</div>
  <div>PAN/VAT: {{company_tax_number}}</div>
</div>

<h2 style="text-align:center;">{$title}</h2>

<table style="width:100%;border:none;margin-bottom:12px;">
  <tr>
    <td style="border:none;padding:2px 4px;width:50%;">
      <strong>Document No:</strong> {{document_number}}<br>
      <strong>Reference No:</strong> {{reference_no}}<br>
      <strong>Branch:</strong> {{branch_name}}
    </td>
    <td style="border:none;padding:2px 4px;width:50%;text-align:right;">
      <strong>Date:</strong> {{document_date}}<br>
      <strong>Copy:</strong> {{copy_type}}
    </td>
  </tr>
</table>

<div class="customer-info">
  <strong>Customer:</strong> {{customer_name}}<br>
  {{customer_address}}<br>
  PAN/VAT: {{customer_tax_number}}
</div>

{{items_table}}

<table class="totals">
  <tr><td>Subtotal</td><td class="text-right">{{subtotal}}</td></tr>
  <tr><td>Discount</td><td class="text-right">{{discount_amount}}</td></tr>
  <tr><td>Tax</td><td class="text-right">{{tax_amount}}</td></tr>
  <tr><td>Adjustments</td><td class="text-right">{{bill_sundry_amount}}</td></tr>
  <tr class="grand-total"><td>Total</td><td class="text-right">{{total_amount}}</td></tr>
</table>

<div class="notes"><strong>Notes:</strong><br>{{notes}}</div>
HTML;
        }

        if ($key === 'manjushree_invoice') {
            return $this->manjushreeTemplateBody();
        }

        if ($key === 'purchase_return_debit_note') {
            return $this->purchaseReturnDebitNoteBody();
        }

        return "<div>{{$name}} template content.</div>";
    }

    private function manjushreeTemplateBody(): string
    {
        return <<<'MANJUSHREE_HTML'
<div style="font-family:Arial,Helvetica Neue,Helvetica,sans-serif;color:#16233b;font-size:10.5px;position:relative;">

<div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);opacity:0.08;width:65mm;pointer-events:none;"><img src="{{company_logo}}" style="width:100%;" /></div>

<div style="display:flex;justify-content:space-between;align-items:flex-start;padding-bottom:8px;border-bottom:2px solid #16233b;">
  <div style="display:flex;gap:12px;align-items:end;">
    <div style="width:55px;aspect-ratio:1;display:flex;align-items:center;justify-content:center;flex:none;background:#e7f0f9;border-radius:50%;overflow:hidden;">
      <span style="color:#155fa0;font-size:20px;font-weight:700;">+</span>
    </div>
    <div>
      <p style="font-family:Georgia,Times New Roman,serif;font-size:17px;font-weight:700;margin:0;">{{company_name}}</p>
      <p style="margin:1px 0 0;font-size:10px;color:#5c6b80;">{{company_address}}</p>
    </div>
  </div>
  <div style="text-align:right;font-size:10px;color:#5c6b80;line-height:1.45;white-space:nowrap;">
    PAN: <strong>{{company_tax_number}}</strong><br>
    Phone: {{company_phone}}<br>
    Email: {{company_email}}
  </div>
</div>

<div style="margin-top:8px;background:#e7f0f9;border:1px solid #155fa0;border-radius:3px;padding:5px 10px;text-align:center;">
  <h1 style="font-size:13px;text-transform:uppercase;letter-spacing:1px;margin:0;color:#155fa0;">Invoice</h1>
  <p style="font-size:9.5px;color:#155fa0;font-weight:500;text-transform:uppercase;font-style:italic;margin-top:1px;">{{copy_type}}</p>
</div>

<div style="margin-top:8px;display:grid;grid-template-columns:1.4fr 1fr;border:1px solid #d7e0ea;border-radius:3px;overflow:hidden;">
  <div style="padding:6px 8px;border-right:1px solid #d7e0ea;">
    <div style="font-size:9.5px;text-transform:uppercase;letter-spacing:0.5px;color:#155fa0;font-weight:700;margin-bottom:3px;">Invoiced To</div>
    <div style="display:flex;gap:4px;font-size:10.5px;line-height:1.45;"><span style="flex:none;width:58px;color:#5c6b80;font-size:9.5px;">Name</span><span style="font-weight:600;">{{customer_name}}</span></div>
    <div style="display:flex;gap:4px;font-size:10.5px;line-height:1.45;"><span style="flex:none;width:58px;color:#5c6b80;font-size:9.5px;">Address</span><span style="font-weight:600;">{{customer_address}}</span></div>
    <div style="display:flex;gap:4px;font-size:10.5px;line-height:1.45;"><span style="flex:none;width:58px;color:#5c6b80;font-size:9.5px;">Phone</span><span style="font-weight:600;">{{customer_phone}}</span></div>
    <div style="display:flex;gap:4px;font-size:10.5px;line-height:1.45;"><span style="flex:none;width:58px;color:#5c6b80;font-size:9.5px;">Buyer PAN</span><span style="font-weight:600;">{{customer_tax_number}}</span></div>
  </div>
  <div style="padding:6px 8px;">
    <div style="font-size:9.5px;text-transform:uppercase;letter-spacing:0.5px;color:#155fa0;font-weight:700;margin-bottom:3px;">Payment Details</div>
    <div style="display:flex;gap:4px;font-size:10.5px;line-height:1.45;"><span style="flex:none;width:58px;color:#5c6b80;font-size:9.5px;">Invoice No</span><span style="font-weight:600;">{{document_number}}</span></div>
    <div style="display:flex;gap:4px;font-size:10.5px;line-height:1.45;"><span style="flex:none;width:58px;color:#5c6b80;font-size:9.5px;">TXN Date</span><span style="font-weight:600;">{{document_date_bs}} ({{document_date}})</span></div>
    <div style="display:flex;gap:4px;font-size:10.5px;line-height:1.45;"><span style="flex:none;width:58px;color:#5c6b80;font-size:9.5px;">Inv Date</span><span style="font-weight:600;">{{document_date_bs}} ({{document_date}})</span></div>
    <div style="display:flex;gap:4px;font-size:10.5px;line-height:1.45;"><span style="flex:none;width:58px;color:#5c6b80;font-size:9.5px;">Mode</span><span style="font-weight:600;">{{payment_terms}}</span></div>
  </div>
</div>

<div style="margin:12px 0 4px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;color:#155fa0;display:flex;align-items:center;gap:6px;">
  Services / Items Billed
  <span style="content:'';flex:1;height:1px;background:#d7e0ea;"></span>
</div>

{{description_items_table}}

<div style="display:flex;justify-content:flex-end;">
  <table style="width:62%;border-collapse:collapse;font-size:10.5px;">
    <tr><td style="padding:4px 6px;border-bottom:1px solid #d7e0ea;color:#5c6b80;">Subtotal Amount</td><td style="padding:4px 6px;border-bottom:1px solid #d7e0ea;text-align:right;font-weight:600;font-variant-numeric:tabular-nums;">{{currency_symbol}}{{subtotal}}</td></tr>
    <tr><td style="padding:4px 6px;border-bottom:1px solid #d7e0ea;color:#5c6b80;">Health Equity Fee @ 13%</td><td style="padding:4px 6px;border-bottom:1px solid #d7e0ea;text-align:right;font-weight:600;font-variant-numeric:tabular-nums;">{{currency_symbol}}{{tax_amount}}</td></tr>
    <tr><td style="padding:4px 6px;border-bottom:none;border-top:2px solid #16233b;font-size:13px;font-weight:700;padding-top:6px;">Grand Total</td><td style="padding:4px 6px;border-bottom:none;border-top:2px solid #16233b;font-size:13px;font-weight:700;padding-top:6px;text-align:right;font-variant-numeric:tabular-nums;color:#155fa0;">{{currency_symbol}}{{total_amount}}</td></tr>
  </table>
</div>

<div style="margin-top:8px;font-size:10.5px;border-left:3px solid #155fa0;padding:4px 8px;background:#e7f0f9;border-radius:0 3px 3px 0;">
  <span style="text-transform:uppercase;font-size:9px;letter-spacing:0.4px;color:#155fa0;font-weight:700;display:block;margin-bottom:1px;">Amount in Words</span>
  {{amount_in_words}}
</div>

<div style="margin-top:8px;font-size:9.5px;color:#5c6b80;line-height:1.5;border-top:1px dashed #d7e0ea;padding-top:5px;">
  This invoice is issued in accordance with Section 17 of the Finance Act, 2083. A 3% Health Equity Fee has been levied on all applicable service charges as per Schedule-8 of the Act.
</div>

<div style="margin-top:70px;display:flex;justify-content:end;">
  <div style="width:38%;text-align:center;">
    <div style="border-top:1px solid #16233b;margin-bottom:4px;padding-top:4px;"></div>
    <div style="font-size:11px;font-weight:700;">Authorised Signatory</div>
    <div style="font-size:9.5px;color:#5c6b80;text-transform:uppercase;letter-spacing:0.4px;">{{company_name}}</div>
  </div>
</div>

<div style="margin-top:8px;padding-top:3px;border-top:1px solid #d7e0ea;font-size:7.5px;color:#94a3b8;display:flex;justify-content:space-between;">
  <div>Generated by {{generated_by}} · Computer-generated invoice</div>
  <div>Printed Date: {{printed_date_bs}} ({{printed_date}})</div>
</div>

</div>
MANJUSHREE_HTML;
    }

    private function purchaseReturnDebitNoteBody(): string
    {
        return <<<'DEBIT_NOTE_HTML'
<div style="font-family:Arial,Helvetica Neue,Helvetica,sans-serif;color:#16233b;font-size:10pt;max-width:190mm;margin:0 auto;">

<div style="text-align:center;margin-bottom:16px;border-bottom:2px solid #16233b;padding-bottom:12px;">
  <h1 style="font-size:18pt;margin:0;color:#1f4e79;">{{company_name}}</h1>
  <div style="font-size:9pt;color:#5c6b80;margin-top:4px;">{{company_address}} | PAN/VAT: {{company_tax_number}} | {{company_phone}} | {{company_email}}</div>
  <h2 style="font-size:16pt;margin:12px 0 4px;color:#1f4e79;text-transform:uppercase;letter-spacing:1pt;">DEBIT NOTE</h2>
  <div style="font-size:10pt;color:#dc2626;font-weight:bold;text-transform:uppercase;">PURCHASE RETURN</div>
</div>

<table style="width:100%;border:none;margin-bottom:12px;font-size:9pt;">
  <tr>
    <td style="border:none;padding:2px 8px;width:50%;vertical-align:top;">
      <strong>Debit Note No.:</strong> {{document_number}}<br>
      <strong>Status:</strong> <span style="color:#059669;">Posted</span><br>
      <strong>Branch:</strong> {{branch_name}}<br>
      <strong>Fiscal Year:</strong> {{fiscal_year}}
    </td>
    <td style="border:none;padding:2px 8px;width:50%;text-align:right;vertical-align:top;">
      <strong>Return Date (AD):</strong> {{document_date}}<br>
    </td>
  </tr>
</table>

<div style="border:1px solid #d7e0ea;border-radius:4px;padding:10px;margin-bottom:12px;">
  <h4 style="margin:0 0 6px;font-size:10pt;color:#1f4e79;">SUPPLIER</h4>
  <div style="font-size:9pt;"><strong>Name:</strong> {{customer_name}}</div>
  <div style="font-size:9pt;"><strong>PAN/VAT:</strong> {{customer_tax_number}}</div>
  <div style="font-size:9pt;"><strong>Address:</strong> {{customer_address}}</div>
</div>

<div style="border:1px solid #d7e0ea;border-radius:4px;padding:10px;margin-bottom:12px;">
  <h4 style="margin:0 0 6px;font-size:10pt;color:#1f4e79;">ORIGINAL TAX INVOICE</h4>
  <div style="font-size:9pt;"><strong>Internal Purchase Bill:</strong> {{reference_no}}</div>
  <div style="font-size:9pt;"><strong>Supplier Bill No.:</strong> {{series}}</div>
  <div style="font-size:9pt;"><strong>Reason:</strong> {{notes}}</div>
  <div style="font-size:9pt;"><strong>Supplier Note No.:</strong> {{copy_type}}</div>
</div>

{{items_table}}

<div style="display:flex;justify-content:flex-end;margin-top:8px;">
  <table style="width:55%;border-collapse:collapse;font-size:9pt;">
    <tr><td style="padding:4px 8px;border-bottom:1px solid #d7e0ea;color:#5c6b80;">Gross Return Value</td><td style="padding:4px 8px;text-align:right;font-weight:600;">{{currency_symbol}}{{subtotal}}</td></tr>
    <tr><td style="padding:4px 8px;border-bottom:1px solid #d7e0ea;color:#5c6b80;">Discount Reversal</td><td style="padding:4px 8px;text-align:right;font-weight:600;">({{currency_symbol}}{{discount_amount}})</td></tr>
    <tr><td style="padding:4px 8px;border-bottom:1px solid #d7e0ea;color:#5c6b80;">Taxable Return Value</td><td style="padding:4px 8px;text-align:right;font-weight:600;">{{currency_symbol}}{{tax_amount}}</td></tr>
    <tr><td style="padding:4px 8px;border-bottom:1px solid #d7e0ea;color:#5c6b80;">Input VAT Reversal</td><td style="padding:4px 8px;text-align:right;font-weight:600;color:#dc2626;">{{currency_symbol}}{{bill_sundry_amount}}</td></tr>
    <tr style="border-top:2px solid #16233b;"><td style="padding:6px 8px;font-size:11pt;font-weight:700;">RETURN GRAND TOTAL</td><td style="padding:6px 8px;text-align:right;font-size:11pt;font-weight:700;color:#1f4e79;">{{currency_symbol}}{{total_amount}}</td></tr>
  </table>
</div>

<div style="margin-top:10px;font-size:9pt;border-left:3px solid #1f4e79;padding:6px 10px;background:#f4f7fc;border-radius:0 4px 4px 0;">
  <strong style="text-transform:uppercase;font-size:8pt;color:#1f4e79;">Amount in Words:</strong> {{amount_in_words}}
</div>

<div style="margin-top:40px;display:flex;justify-content:space-between;font-size:9pt;">
  <div style="text-align:center;width:30%;">
    <div style="border-top:1px solid #16233b;padding-top:4px;">Prepared By</div>
  </div>
  <div style="text-align:center;width:30%;">
    <div style="border-top:1px solid #16233b;padding-top:4px;">Posted By</div>
  </div>
  <div style="text-align:center;width:30%;">
    <div style="border-top:1px solid #16233b;padding-top:4px;">Authorized By</div>
  </div>
</div>

<div style="margin-top:16px;padding-top:6px;border-top:1px solid #d7e0ea;font-size:8pt;color:#94a3b8;">
  <span>Purchase Return Voucher: {{copy_type}}</span>
  <span style="float:right;">Printed: {{series}}</span>
</div>

</div>
DEBIT_NOTE_HTML;
    }

    private function salesTemplateFooter(): string
    {
        return <<<'HTML'
<div class="signatures">
  <div class="sig">
    <div>Prepared by</div>
    <div class="line">{{created_by}}</div>
  </div>
  <div class="sig">
    <div>Authorized Signature</div>
    <div class="line"></div>
  </div>
</div>
<div class="footer">
  Printed at: {{printed_at}}
</div>
HTML;
    }

    private function defaultSalesInvoicePayload(): array
    {
        return [
            'name' => 'Default Sales Invoice',
            'description' => 'Default invoice and POS receipt template generated by company setup.',
            'is_default' => true,
            'config' => [
                'colors' => ['primary' => '#1f4e79', 'accent' => '#475467'],
                'font' => ['family' => 'Arial, sans-serif'],
                'layout' => [
                    'paper_size' => 'A4',
                    'orientation' => 'portrait',
                    'duplex' => false,
                    'margins' => ['top' => 18, 'bottom' => 18, 'left' => 14, 'right' => 14],
                ],
            ],
            'header_template' => <<<'HTML'
<div class="header">
  <h1>{{company_name}}</h1>
  <div>{{company_address}}</div>
  <div>{{company_phone}} {{company_email}}</div>
  <div>PAN/VAT: {{company_tax_number}}</div>
</div>
HTML,
            'body_template' => <<<'HTML'
<div class="document-info">
  <strong>Invoice No:</strong> {{document_number}}<br>
  <strong>Date:</strong> {{document_date}}<br>
  <strong>Payment Terms:</strong> {{payment_terms}}
</div>

<div class="customer-info">
  <strong>Bill To:</strong><br>
  {{customer_name}}<br>
  {{customer_address}}<br>
  PAN/VAT: {{customer_tax_number}}
</div>

{{items_table}}

<table class="totals">
  <tr><td>Subtotal</td><td class="text-right">{{subtotal}}</td></tr>
  <tr><td>Discount</td><td class="text-right">{{discount_amount}}</td></tr>
  <tr><td>Tax</td><td class="text-right">{{tax_amount}}</td></tr>
  <tr><td>Round Off</td><td class="text-right">{{round_off}}</td></tr>
  <tr class="grand-total"><td>Grand Total</td><td class="text-right">{{total_amount}}</td></tr>
  <tr><td>Paid</td><td class="text-right">{{paid_amount}}</td></tr>
  <tr><td>Balance Due</td><td class="text-right">{{balance_due}}</td></tr>
</table>

<div class="notes">
  <strong>Amount in words:</strong> {{amount_in_words}}
</div>

{{payments_table}}

<div class="terms">
  {{terms_conditions}}
</div>
HTML,
            'footer_template' => <<<'HTML'
<div class="footer">
  <div>{{branch_name}} {{branch_address}} {{branch_phone}}</div>
  <div style="margin-top: 28px; text-align: right;">Authorized Signature</div>
</div>
HTML,
        ];
    }
}
