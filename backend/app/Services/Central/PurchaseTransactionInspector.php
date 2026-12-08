<?php

declare(strict_types=1);

namespace App\Services\Central;

use Ibiz\Modules\PaymentGateway\Models\AppModulePurchase;

/**
 * Derives central "purchase transactions" from real module purchases
 * (`app_module_purchases`, central). Amounts are platform-billing figures in
 * MAJOR units (matching `packages.price` / the packages admin UI).
 */
class PurchaseTransactionInspector
{
    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function list(
        ?string $search = null,
        ?string $paymentStatus = null,
        ?string $transactionType = null,
        ?string $paymentMethod = null,
    ): array {
        $rows = AppModulePurchase::query()
            ->with(['tenant', 'module'])
            ->orderByDesc('purchased_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (AppModulePurchase $purchase): array => $this->row($purchase));

        if ($transactionType !== null && $transactionType !== '') {
            $rows = $rows->where('transaction_type', $transactionType);
        }

        if ($paymentStatus !== null && $paymentStatus !== '') {
            $rows = $rows->where('payment_status', $paymentStatus);
        }

        if ($paymentMethod !== null && $paymentMethod !== '') {
            $rows = $rows->where('payment_method', $paymentMethod);
        }

        if ($search !== null && $search !== '') {
            $needle = mb_strtolower(trim($search));
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower((string) $row['tenant_name']), $needle)
                || str_contains(mb_strtolower((string) $row['transaction_reference']), $needle)
                || str_contains(mb_strtolower((string) $row['package_name']), $needle));
        }

        $rows = $rows->values()->all();

        return ['items' => $rows, 'total' => count($rows)];
    }

    /**
     * @return array<string, mixed>
     */
    public function row(AppModulePurchase $purchase): array
    {
        return [
            'id' => $purchase->id,
            'tenant_id' => $purchase->tenant_id,
            'tenant_name' => $purchase->tenant?->name,
            'company_name' => null,
            'package_id' => null,
            'package_name' => $purchase->module?->display_name,
            'transaction_reference' => $purchase->gateway_reference
                ?: 'PUR-'.str_pad((string) $purchase->id, 6, '0', STR_PAD_LEFT),
            'transaction_type' => 'addon',
            'amount' => (int) $purchase->price,
            'currency' => 'NPR',
            'payment_method' => $purchase->gateway_definition_key,
            'payment_status' => $this->paymentStatus($purchase->status),
            'transaction_status' => $this->transactionStatus($purchase->status),
            'purchased_at' => $purchase->purchased_at?->toISOString()
                ?? $purchase->created_at?->toISOString(),
            'invoice_number' => null,
            'remarks' => null,
            'created_at' => $purchase->created_at?->toISOString(),
        ];
    }

    private function paymentStatus(?string $status): string
    {
        return match ($status) {
            'active' => 'paid',
            'failed' => 'failed',
            default => 'pending',
        };
    }

    private function transactionStatus(?string $status): string
    {
        return match ($status) {
            'active' => 'completed',
            'failed' => 'failed',
            default => 'pending',
        };
    }
}
