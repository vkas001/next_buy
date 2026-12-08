<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Resources;

use App\Models\Tenant\Terminal\TerminalSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $sales = $this->whenLoaded('sales', fn () => $this->sales->map(fn ($sale) => [
            'id' => (int) $sale->id,
            'sales_document_id' => (int) $sale->sales_document_id,
            'document_number' => $sale->document_number,
            'payment_type' => $sale->payment_type,
            'total_amount' => (int) $sale->total_amount,
            'cash_amount' => (int) $sale->cash_amount,
            'card_amount' => (int) $sale->card_amount,
        ]));

        return [
            'id' => $this->id,
            'terminal_id' => (int) $this->terminal_id,
            'terminal' => $this->whenLoaded('terminal', fn () => $this->terminal ? [
                'id' => (int) $this->terminal->id,
                'name' => $this->terminal->name,
                'terminal_code' => $this->terminal->terminal_code,
            ] : null),
            'session_number' => $this->session_number,
            'status' => $this->status,
            'opened_at' => $this->started_at?->toISOString(),
            'closed_at' => $this->ended_at?->toISOString(),
            'opening_cash' => (int) $this->opening_cash_amount,
            'closing_cash' => (int) $this->closing_cash_amount,
            'expected_cash' => (int) $this->expected_cash_amount,
            'difference_amount' => (int) $this->cash_difference,
            'cash_sales_total' => (int) $this->total_cash_sales,
            'card_sales_total' => (int) $this->total_card_sales,
            'total_sales' => (int) $this->total_sales,
            'sale_count' => (int) $this->total_invoices,
            'notes' => $this->closing_notes ?? $this->opening_notes,
            'opening_notes' => $this->opening_notes,
            'closing_notes' => $this->closing_notes,
            'is_non_closed' => in_array($this->status, TerminalSession::NON_CLOSED_STATUSES, true),
            'can_close' => in_array($this->status, [
                TerminalSession::STATUS_OPEN,
                TerminalSession::STATUS_ACTIVE,
            ], true),
            'sales' => $sales,
            'cash_counts' => $this->whenLoaded('cashCounts', fn () => $this->cashCounts->map(fn ($count) => [
                'cash_denomination_id' => (int) $count->cash_denomination_id,
                'quantity' => (int) $count->quantity,
            ])),
            'payment_counts' => $this->whenLoaded('paymentCounts', fn () => $this->paymentCounts->map(fn ($count) => [
                'payment_method_id' => (int) $count->payment_method_id,
                'counted_amount' => (int) $count->counted_amount,
            ])),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
