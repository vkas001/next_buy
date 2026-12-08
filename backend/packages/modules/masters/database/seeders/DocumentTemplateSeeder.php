<?php

namespace Ibiz\Modules\Masters\Database\Seeders;

use App\Models\Company;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DocumentTemplateSeeder extends Seeder
{
    private array $templateConfig = [
        'colors' => ['primary' => '#1f4e79', 'accent' => '#475467'],
        'font' => ['family' => 'Arial, sans-serif'],
        'layout' => [
            'paper_size' => 'A4',
            'orientation' => 'portrait',
            'duplex' => false,
            'margins' => ['top' => 18, 'bottom' => 18, 'left' => 14, 'right' => 14],
        ],
    ];

    private array $posConfig = [
        'colors' => ['primary' => '#1f4e79', 'accent' => '#475467'],
        'font' => ['family' => 'Arial, sans-serif'],
        'layout' => [
            'paper_size' => '80mm',
            'orientation' => 'portrait',
            'duplex' => false,
            'margins' => ['top' => 4, 'bottom' => 4, 'left' => 3, 'right' => 3],
        ],
    ];

    public function run(): void
    {
        if (! Schema::hasTable('document_templates') || ! Schema::hasTable('companies')) {
            return;
        }

        Company::query()->each(function (Company $company): void {
            $this->ensureTemplatesForCompany($company);
        });
    }

    private function ensureTemplatesForCompany(Company $company): void
    {
        $companyId = (int) $company->id;

        $salesInvoice = $this->firstOrCreateTemplate($companyId, 'Default Sales Invoice', true, $this->templateConfig, $this->salesInvoiceHeader(), $this->salesInvoiceBody(), $this->salesInvoiceFooter());
        $posReceipt = $this->firstOrCreateTemplate($companyId, 'Default POS Receipt', false, $this->posConfig, null, $this->posReceiptBody(), null);
        $paymentReceipt = $this->firstOrCreateTemplate($companyId, 'Payment Receipt', false, $this->templateConfig, $this->paymentReceiptHeader(), $this->paymentReceiptBody(), $this->paymentReceiptFooter());
        $this->firstOrCreateTemplate($companyId, 'Payment Receipt — Formal English', false, $this->templateConfig, null, $this->paymentReceiptFormalEnglishBody(), null);
        $salesCreditNote = $this->firstOrCreateTemplate($companyId, 'Sales Credit Note', false, $this->templateConfig, $this->salesInvoiceHeader(), $this->salesNoteBody('Credit Note'), $this->salesInvoiceFooter());
        $salesDebitNote = $this->firstOrCreateTemplate($companyId, 'Sales Debit Note', false, $this->templateConfig, $this->salesInvoiceHeader(), $this->salesNoteBody('Debit Note'), $this->salesInvoiceFooter());

        $this->firstOrCreateTemplate($companyId, 'Sales Voucher', false, $this->templateConfig, $this->voucherHeader(), $this->voucherBody('Sales Voucher'), $this->voucherFooter());
        $this->firstOrCreateTemplate($companyId, 'Credit Note', false, $this->templateConfig, $this->voucherHeader(), $this->voucherBody('Credit Note'), $this->voucherFooter());
        $this->firstOrCreateTemplate($companyId, 'Sales Return', false, $this->templateConfig, $this->voucherHeader(), $this->voucherBody('Sales Return'), $this->voucherFooter());
        $this->firstOrCreateTemplate($companyId, 'Journal Voucher', false, $this->templateConfig, $this->voucherHeader(), $this->voucherBody('Journal Voucher'), $this->voucherFooter());
        $this->firstOrCreateTemplate($companyId, 'Receipt Voucher', false, $this->templateConfig, $this->voucherHeader(), $this->voucherBody('Receipt Voucher'), $this->voucherFooter());
        $this->firstOrCreateTemplate($companyId, 'Payment Voucher', false, $this->templateConfig, $this->voucherHeader(), $this->voucherBody('Payment Voucher'), $this->voucherFooter());
        $this->firstOrCreateTemplate($companyId, 'Contra Voucher', false, $this->templateConfig, $this->voucherHeader(), $this->voucherBody('Contra Voucher'), $this->voucherFooter());

        $purchaseBill = $this->firstOrCreateTemplate($companyId, 'Purchase Bill', false, $this->templateConfig, $this->purchaseBillHeader(), $this->purchaseBillBody(), $this->purchaseBillFooter());
        $this->firstOrCreateTemplate($companyId, 'Purchase Bill — Formal English', false, $this->templateConfig, null, $this->purchaseBillFormalEnglishBody(), null);

        $this->linkSalesDocumentType($companyId, 'invoice', $salesInvoice->id);
        $this->linkSalesDocumentType($companyId, 'quotation', $salesInvoice->id);
        $this->linkSalesDocumentType($companyId, 'sales_order', $salesInvoice->id);
        $this->linkSalesDocumentType($companyId, 'credit_note', $salesCreditNote->id, true);
        $this->linkSalesDocumentType($companyId, 'debit_note', $salesDebitNote->id, true);
        $this->linkSalesDocumentType($companyId, 'pos_receipt', $posReceipt->id);
        $this->linkSalesDocumentType($companyId, 'payment_receipt', $paymentReceipt->id);

        $this->linkVoucherType($companyId, 'SV', 'Sales Voucher');
        $this->linkVoucherType($companyId, 'CN', 'Credit Note');
        $this->linkVoucherType($companyId, 'SR', 'Sales Return');
        $this->linkVoucherType($companyId, 'JV', 'Journal Voucher');
        $this->linkVoucherType($companyId, 'RV', 'Receipt Voucher');
        $this->linkVoucherType($companyId, 'PV', 'Payment Voucher');
        $this->linkVoucherType($companyId, 'CV', 'Contra Voucher');
        $this->linkPurchaseType($companyId, $purchaseBill->id);
    }

    private function firstOrCreateTemplate(int $companyId, string $name, bool $isDefault, array $config, ?string $header, string $body, ?string $footer): DocumentTemplate
    {
        $existing = DocumentTemplate::withoutGlobalScope('tenant_filter')
            ->where('company_id', $companyId)
            ->where('name', $name)
            ->first();

        if ($existing) {
            return $existing;
        }

        return DocumentTemplate::query()->create([
            'company_id' => $companyId,
            'name' => $name,
            'description' => "Default {$name} template generated by system seeder.",
            'is_default' => $isDefault,
            'config' => $config,
            'header_template' => $header,
            'body_template' => $body,
            'footer_template' => $footer,
        ]);
    }

    private function linkSalesDocumentType(
        int $companyId,
        string $code,
        int $templateId,
        bool $replaceGeneratedInvoiceTemplate = false,
    ): void {
        if (! Schema::hasColumn('sales_document_types', 'document_template_id')) {
            return;
        }

        $replaceableTemplateIds = collect();
        if ($replaceGeneratedInvoiceTemplate) {
            $replaceableTemplateIds = DocumentTemplate::withoutGlobalScope('tenant_filter')
                ->where('company_id', $companyId)
                ->where('name', 'Default Sales Invoice')
                ->whereIn('description', [
                    'Default Default Sales Invoice template generated by system seeder.',
                    'Default invoice and POS receipt template generated by company setup.',
                ])
                ->pluck('id');
        }

        DB::table('sales_document_types')
            ->where('company_id', $companyId)
            ->where('code', $code)
            ->where(function ($query) use ($replaceableTemplateIds): void {
                $query->whereNull('document_template_id');
                if ($replaceableTemplateIds->isNotEmpty()) {
                    $query->orWhereIn('document_template_id', $replaceableTemplateIds);
                }
            })
            ->update(['document_template_id' => $templateId]);
    }

    private function linkVoucherType(int $companyId, string $code, string $templateName): void
    {
        if (! Schema::hasColumn('voucher_types', 'document_template_id')) {
            return;
        }

        $template = DocumentTemplate::withoutGlobalScope('tenant_filter')
            ->where('company_id', $companyId)
            ->where('name', $templateName)
            ->value('id');

        if (! $template) {
            return;
        }

        DB::table('voucher_types')
            ->where('company_id', $companyId)
            ->where('code', $code)
            ->whereNull('document_template_id')
            ->update(['document_template_id' => $template]);
    }

    private function salesInvoiceHeader(): string
    {
        return <<<'HTML'
<div class="header">
  <h1>{{company_name}}</h1>
  <div>{{company_address}}</div>
  <div>{{company_phone}} {{company_email}}</div>
  <div>Tax No: {{company_tax_number}}</div>
</div>
HTML;
    }

    private function salesInvoiceBody(): string
    {
        return <<<'HTML'
<div class="document-info">
  <strong>Invoice No:</strong> {{document_number}}<br>
  <strong>Date:</strong> {{document_date}}<br>
  <strong>Payment Terms:</strong> {{payment_terms}}
</div>

<div class="customer-info">
  <strong>Bill To:</strong><br>
  {{customer_name}}<br>
  {{customer_address}}<br>
  Tax No: {{customer_tax_number}}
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
HTML;
    }

    private function salesInvoiceFooter(): string
    {
        return <<<'HTML'
<div class="footer">
  <div>{{branch_name}} {{branch_address}} {{branch_phone}}</div>
  <div style="margin-top: 28px; text-align: right;">Authorized Signature</div>
</div>
HTML;
    }

    private function salesNoteBody(string $title): string
    {
        return <<<HTML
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

    private function posReceiptBody(): string
    {
        return <<<'HTML'
<div style="text-align:center;font-size:9pt;">
  <strong>{{company_name}}</strong><br>
  {{branch_name}}<br>
  {{company_address}}<br>
  {{company_phone}}
</div>
<hr>
<strong>POS Receipt #:</strong> {{document_number}}<br>
<strong>Date:</strong> {{document_date}}<br>
<strong>Customer:</strong> {{customer_name}}<br>
{{items_table}}
<hr>
<table style="width:100%;font-size:9pt;">
  <tr><td>Subtotal</td><td style="text-align:right;">{{subtotal}}</td></tr>
  <tr><td>Discount</td><td style="text-align:right;">{{discount_amount}}</td></tr>
  <tr><td>Tax</td><td style="text-align:right;">{{tax_amount}}</td></tr>
  <tr><td><strong>Total</strong></td><td style="text-align:right;"><strong>{{total_amount}}</strong></td></tr>
  <tr><td>Paid</td><td style="text-align:right;">{{paid_amount}}</td></tr>
  <tr><td>Change</td><td style="text-align:right;">{{change_amount}}</td></tr>
</table>
<table class="cash-breakdown" style="width:100%;font-size:9pt;">
  <thead><tr><th style="text-align:left;">Denomination</th><th style="text-align:right;">Count</th><th style="text-align:right;">Amount</th></tr></thead>
  <tbody>
{{#each totals.cash_breakdown_rows}}
    <tr><td>{{name}}</td><td style="text-align:right;">{{count}}</td><td style="text-align:right;">{{subtotal_text}}</td></tr>
{{/each}}
  </tbody>
</table>
<div style="margin-top:4px;font-size:8pt;"><strong>In words:</strong> {{totals.cash_breakdown_in_words}}</div>
<hr>
<div style="text-align:center;font-size:8pt;">
  {{notes}}<br>
  {{copy_type}}
</div>
HTML;
    }

    private function paymentReceiptHeader(): string
    {
        return <<<'HTML'
<div class="header">
  <h1>{{company_name}}</h1>
  <div>{{company_address}}</div>
  <div>{{company_phone}} {{company_email}}</div>
</div>
HTML;
    }

    private function paymentReceiptBody(): string
    {
        return <<<'HTML'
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

    private function paymentReceiptFooter(): string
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

    private function voucherHeader(): string
    {
        return <<<'HTML'
<div class="header">
  <h1>{{company_name}}</h1>
  <div>{{company_address}}</div>
  <div>{{company_phone}} {{company_email}}</div>
</div>
HTML;
    }

    private function voucherBody(string $title): string
    {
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

    private function voucherFooter(): string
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

    private function paymentReceiptFormalEnglishBody(): string
    {
        return <<<'FORMAL_HTML'
<article class="payment-receipt">
  <header class="receipt-header">
    <h1 class="receipt-company-name">{{company_name}}</h1>
    <div class="receipt-company-details">
      {{company_address}}<br>
      PAN/VAT: {{company_pan}} | Phone: {{company_phone}}{{#company_email}} | {{company_email}}{{/company_email}}
    </div>
    <h2 class="receipt-title">PAYMENT RECEIPT</h2>
  </header>

  <section class="receipt-meta">
    <div class="receipt-meta-column">
      <div><strong>Receipt Ref.:</strong> {{receipt_reference}}</div>
      <div><strong>Customer:</strong> {{customer_name}}</div>
      <div><strong>Customer PAN/VAT:</strong> {{customer_pan}}</div>
      <div><strong>Customer Address:</strong> {{customer_address}}</div>
    </div>
    <div class="receipt-meta-column">
      <div><strong>Receipt Date (BS):</strong> {{receipt_date_bs}}</div>
      <div><strong>Receipt Date (AD):</strong> {{receipt_date_ad}}</div>
      <div><strong>Branch:</strong> {{branch_name}}</div>
      <div><strong>Fiscal Year:</strong> {{fiscal_year}}</div>
    </div>
  </section>

  <section class="received-summary">
    <div><strong>Received With Thanks From:</strong> {{customer_name}}</div>
    <div class="receipt-amount">Amount Received: NPR {{amount_received}}</div>
    <div><em>Amount in Words: {{amount_in_words}}</em></div>
  </section>

  <section class="allocation-section">
    <h3 class="section-title">Payment Allocation</h3>
    <table class="receipt-table allocation-table">
      <thead>
        <tr>
          <th style="width:5%">S.N.</th>
          <th style="width:20%">Invoice No.</th>
          <th style="width:18%">Invoice Date</th>
          <th style="width:19%" class="numeric">Invoice Total</th>
          <th style="width:19%" class="numeric">Amount Applied</th>
          <th style="width:19%" class="numeric">Remaining Balance</th>
        </tr>
      </thead>
      <tbody>
        {{allocation_rows}}
      </tbody>
    </table>
  </section>

  <section class="payment-method-section">
    <h3 class="section-title">Payment Methods</h3>
    <table class="receipt-table payment-method-table">
      <thead>
        <tr>
          <th style="width:5%">S.N.</th>
          <th style="width:22%">Method</th>
          <th style="width:28%">Reference</th>
          <th style="width:22%">Bank / Wallet</th>
          <th style="width:23%" class="numeric">Amount</th>
        </tr>
      </thead>
      <tbody>
        {{payment_rows}}
      </tbody>
    </table>
  </section>

  <section class="balance-summary-section">
    <table class="balance-summary">
      <tr><td>Invoice Total</td><td class="numeric">{{invoice_total}}</td></tr>
      <tr><td>Previously Paid</td><td class="numeric">{{previously_paid}}</td></tr>
      <tr class="total-row"><td>Current Receipt</td><td class="numeric">{{current_receipt}}</td></tr>
      <tr><td>Total Paid</td><td class="numeric">{{total_paid}}</td></tr>
      <tr class="remaining-row"><td>Remaining Balance</td><td class="numeric">{{remaining_balance}}</td></tr>
      <tr><td>Status</td><td class="numeric">{{payment_status_label}}</td></tr>
    </table>
  </section>

  <section class="voucher-references">
    <strong>Receipt Vouchers:</strong> {{receipt_voucher_numbers}}<br>
    <strong>Remarks:</strong> Payment received against {{document_number}}
  </section>

  <section class="signature-section">
    <div>
      <div style="margin-top:40px;border-top:1px solid #000;padding-top:4px;">Customer Signature</div>
    </div>
    <div>
      <div style="margin-top:40px;border-top:1px solid #000;padding-top:4px;">Authorized Signature</div>
    </div>
  </section>

  <footer class="receipt-footer">
    <div>Received By: {{received_by}}</div>
    <div>Printed At (BS): {{printed_at_bs}}</div>
    <div>Printed At (AD): {{printed_at_ad}}</div>
    <div class="copy-label">{{copy_label}}</div>
  </footer>
</article>
FORMAL_HTML;
    }

    private function purchaseBillFormalEnglishBody(): string
    {
        return <<<'PBHTML'
<article class="pb-document">
  <header class="pb-header">
    <h1 class="pb-company-name">{{company_name}}</h1>
    <div class="pb-company-details">
      {{company_address}}<br>
      PAN/VAT: {{company_pan}} | Phone: {{company_phone}}{{#company_email}} | {{company_email}}{{/company_email}}
    </div>
    <h2 class="pb-title">PURCHASE BILL</h2>
    <div class="pb-subtitle">INTERNAL SUPPLIER BILL RECORD</div>
  </header>

  <section class="pb-meta">
    <div class="pb-meta-col">
      <div><strong>Internal Bill No.:</strong> {{bill_no}}</div>
      <div><strong>Series:</strong> {{series}}</div>
      <div><strong>Purchase Type:</strong> {{purchase_type}}</div>
      <div><strong>Source:</strong> {{source_label}}</div>
    </div>
    <div class="pb-meta-col">
      <div><strong>Bill Date (BS):</strong> {{bill_date_bs}}</div>
      <div><strong>Bill Date (AD):</strong> {{bill_date_ad}}</div>
      <div><strong>Due Date:</strong> {{due_date}}</div>
      <div><strong>Fiscal Year:</strong> {{fiscal_year}}</div>
    </div>
  </section>

  <section class="pb-section">
    <div class="pb-section-title">SUPPLIER DETAILS</div>
    <div><strong>Supplier Name:</strong> {{supplier_name}}</div>
    <div><strong>Supplier PAN/VAT:</strong> {{supplier_pan}}</div>
    <div><strong>Supplier Address:</strong> {{supplier_address}}</div>
    <div><strong>Supplier Phone:</strong> {{supplier_phone}}</div>
    <div><strong>Supplier Bill No.:</strong> {{supplier_bill_no}}</div>
    <div><strong>Supplier Bill Date:</strong> {{supplier_bill_date}}</div>
  </section>

  <section class="pb-section">
    <div class="pb-section-title">SOURCE REFERENCES</div>
    <div><strong>Purchase Order:</strong> {{po_reference}}</div>
    <div><strong>GRN:</strong> {{grn_reference}}</div>
    <div><strong>Reference:</strong> {{reference_no}}</div>
  </section>

  <table class="pb-items">
    <thead><tr>
      <th style="width:5%">S.N.</th>
      <th style="width:11%">HS Code</th>
      <th style="width:31%">Item / Description</th>
      <th style="width:10%">Variant</th>
      <th style="width:8%">Unit</th>
      <th style="width:9%" class="numeric">Qty</th>
      <th style="width:12%" class="numeric">Rate</th>
      <th style="width:14%" class="numeric">Amount</th>
    </tr></thead>
    <tbody>
      {{items_table}}
    </tbody>
  </table>

  <section class="pb-totals">
    <table class="pb-totals-table">
      <tr><td>Gross Item Value</td><td class="numeric">{{gross_value}}</td></tr>
      <tr><td>Item Discount</td><td class="numeric">{{line_discount}}</td></tr>
      {{bill_sundries_rows}}
      <tr><td>Taxable Amount</td><td class="numeric">{{taxable_amount}}</td></tr>
      <tr><td>Input Tax</td><td class="numeric">{{tax_amount}}</td></tr>
      <tr><td>Round Off</td><td class="numeric">{{round_off}}</td></tr>
      <tr class="pb-grand-total"><td>GRAND TOTAL</td><td class="numeric">{{grand_total}}</td></tr>
    </table>
  </section>

  <section class="pb-words">
    <strong>Amount in Words:</strong> {{amount_in_words}}
  </section>

  <section class="pb-posting">
    <div><strong>Stock Source:</strong> {{stock_source_label}}</div>
    <div><strong>Purchase Voucher:</strong> {{purchase_voucher_number}}</div>
    <div><strong>Posting Status:</strong> Posted</div>
  </section>

  <section class="pb-signature">
    <div><div class="pb-sig-line">Prepared By</div></div>
    <div><div class="pb-sig-line">Verified By</div></div>
    <div><div class="pb-sig-line">Authorized By</div></div>
  </section>

  <footer class="pb-footer">
    <div>Printed At: {{printed_at}}</div>
    <div>{{copy_label}}</div>
  </footer>
</article>
PBHTML;
    }

    private function linkPurchaseType(int $companyId, int $templateId): void
    {
        if (! Schema::hasColumn('purchase_types', 'document_template_id')) {
            return;
        }

        DB::table('purchase_types')
            ->where('company_id', $companyId)
            ->whereNull('document_template_id')
            ->update(['document_template_id' => $templateId]);
    }

    private function purchaseBillHeader(): string
    {
        return <<<'HTML'
<div class="header">
  <h1>{{company_name}}</h1>
  <div>{{company_address}}</div>
  <div>{{company_phone}} {{company_email}}</div>
  <div>Tax No: {{company_tax_number}}</div>
</div>
HTML;
    }

    private function purchaseBillBody(): string
    {
        return <<<'HTML'
<div style="text-align:center;margin-bottom:15px;">
  <h2 style="margin:0;">Purchase Bill</h2>
  <div style="margin-top:6px;">{{status_badge}}</div>
</div>

<table style="width:100%;border:none;margin-bottom:12px;">
  <tr>
    <td style="border:none;padding:2px 4px;width:50%;vertical-align:top;">
      <strong>Supplier:</strong><br>
      {{supplier_name}}<br>
      {{supplier_address}}<br>
      {{supplier_phone}}<br>
      Tax No: {{supplier_tax_number}}
    </td>
    <td style="border:none;padding:2px 4px;width:50%;text-align:right;vertical-align:top;">
      <strong>Bill No:</strong> {{bill_no}}<br>
      <strong>Supplier Ref:</strong> {{supplier_bill_no}}<br>
      <strong>Bill Date:</strong> {{bill_date}}<br>
      <strong>Due Date:</strong> {{due_date}}<br>
      <strong>Purchase Type:</strong> {{purchase_type}}<br>
      <strong>Branch:</strong> {{branch_name}}<br>
      <strong>Fiscal Year:</strong> {{fiscal_year}}
    </td>
  </tr>
</table>

{{items_table}}

<table class="totals">
  <tr><td>Subtotal</td><td class="text-right">{{subtotal}}</td></tr>
  <tr><td>Discount</td><td class="text-right">{{discount_total}}</td></tr>
  <tr><td>Taxable Amount</td><td class="text-right">{{taxable_amount}}</td></tr>
  <tr><td>Tax</td><td class="text-right">{{tax_total}}</td></tr>
  <tr><td>Sundry / Adjustments</td><td class="text-right">{{sundry_total}}</td></tr>
  <tr class="grand-total"><td>Grand Total</td><td class="text-right">{{grand_total}}</td></tr>
  <tr><td>Paid</td><td class="text-right">{{paid_amount}}</td></tr>
  <tr><td>Balance Due</td><td class="text-right">{{balance_amount}}</td></tr>
</table>

<div class="notes">
  <strong>Amount in words:</strong> {{amount_in_words}}
</div>

{{sundries_table}}

<div class="notes">
  <strong>Notes:</strong><br>
  {{notes}}
</div>
HTML;
    }

    private function purchaseBillFooter(): string
    {
        return <<<'HTML'
<div class="footer">
  <div>{{branch_name}} {{branch_address}} {{branch_phone}}</div>
  <div style="margin-top: 28px; text-align: right;">Authorized Signature</div>
</div>
HTML;
    }
}
