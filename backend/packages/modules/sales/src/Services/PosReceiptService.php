<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use App\Models\Tenant\Terminal\TerminalPrintJob;
use Ibiz\Modules\Sales\Models\SalesDocument;

/**
 * Renders a POS receipt/print document for a sales document and enqueues it as
 * a terminal print job. The backend owns the receipt layout so every external
 * POS client prints the same thing (D18).
 */
class PosReceiptService
{
    public function render(SalesDocument $document, string $template = 'receipt'): string
    {
        $document->loadMissing(['items', 'salesDocumentType']);

        $lines = $document->items->map(function ($line): string {
            $name = $line->description ?: ('Item #'.$line->item_id);
            $amount = number_format((int) $line->net_amount);

            return "<tr><td>{$this->e($name)}</td><td>{$line->quantity}</td><td class=\"r\">{$amount}</td></tr>";
        })->implode('');

        $total = number_format((int) $document->total_amount);
        $tax = number_format((int) $document->tax_amount);
        $discount = number_format((int) $document->discount_amount);
        $number = $this->e((string) $document->document_number);
        $date = $this->e((string) $document->document_date);

        return <<<HTML
        <!doctype html><html><head><meta charset="utf-8"><style>
        body{font-family:monospace;font-size:12px;width:280px;margin:0 auto;padding:8px}
        h1{font-size:14px;text-align:center;margin:0 0 6px}
        table{width:100%;border-collapse:collapse}
        td{padding:1px 2px;vertical-align:top}
        td.r{text-align:right}
        .sep{border-top:1px dashed #000;margin:6px 0}
        .tot{font-weight:bold}
        </style></head><body>
        <h1>{$template}</h1>
        <div>Doc: {$number}</div><div>Date: {$date}</div>
        <div class="sep"></div>
        <table><thead><tr><td>Item</td><td>Qty</td><td class="r">Amount</td></tr></thead>
        <tbody>{$lines}</tbody></table>
        <div class="sep"></div>
        <table>
          <tr><td>Discount</td><td class="r">{$discount}</td></tr>
          <tr><td>Tax</td><td class="r">{$tax}</td></tr>
          <tr class="tot"><td>Total</td><td class="r">{$total}</td></tr>
        </table>
        </body></html>
        HTML;
    }

    public function enqueue(TerminalPrintJob $job): TerminalPrintJob
    {
        return $job;
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
