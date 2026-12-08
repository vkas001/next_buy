<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Services;

use Ibiz\Modules\Cafe\Models\CafeOrder;
use Ibiz\Modules\Cafe\Models\CafeOrderLine;
use Ibiz\Modules\Cafe\Models\CafeTable;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Ibiz\Modules\Sales\Services\SalesDocumentService;
use Ibiz\Modules\Sales\Services\SalesPaymentService;
use Ibiz\Modules\Sales\Services\SalesPostingService;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cafe / restaurant order lifecycle.
 *
 * An order is opened for a table or as takeaway/delivery and accumulates lines.
 * All money is integer minor units and totals are always recomputed
 * server-side from the lines — the client never asserts a total. Every write
 * runs inside a transaction.
 *
 * Composition (Plan §6.1 / §4): completing an order posts a core **POS sale**
 * through the sales module — {@see SalesDocumentService::create()} then
 * {@see SalesPostingService::post()} — so the order's money reaches the shared
 * ledger and its item lines deduct stock, instead of living only in cafe
 * tables. Tender (cash/card/QR), split payments and a tip are then captured
 * through {@see SalesPaymentService} and a bill-sundry tip, and recipe
 * ingredients deplete through the inventory module. Nothing here writes a
 * parallel ledger or stock ledger.
 */
class CafeService
{
    private const POS_SALE_TYPE_CODE = 'pos_receipt';

    private const MISC_ITEM_CODE = 'CAFE-MISC';

    private ?int $miscItemId = null;

    private ?int $miscUnitId = null;

    public function __construct(
        private readonly DocumentNumberService $numbering,
        private readonly SalesDocumentService $salesDocuments,
        private readonly SalesPostingService $salesPosting,
        private readonly SalesPaymentService $salesPayments,
        private readonly CafeMenuService $menu,
        private readonly CafeKdsService $kds,
        private readonly CafeRecipeService $recipes,
    ) {}

    /**
     * Create an order, optionally against a table.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrder(array $data): CafeOrder
    {
        return DB::connection('company')->transaction(function () use ($data): CafeOrder {
            $tableId = isset($data['table_id']) && $data['table_id'] !== null
                ? (int) $data['table_id']
                : null;

            $order = CafeOrder::query()->create([
                'table_id' => $tableId,
                'order_no' => $this->numbering->allocate([
                    'numbering_type_key' => 'cafe.order',
                    'document_type' => 'cafe_order',
                ]),
                'type' => $data['type'] ?? CafeOrder::TYPE_DINE_IN,
                'status' => CafeOrder::STATUS_OPEN,
                'total_minor' => 0,
            ]);

            if ($tableId !== null) {
                CafeTable::query()->whereKey($tableId)->update(['status' => CafeTable::STATUS_OCCUPIED]);
            }

            return $order;
        });
    }

    /**
     * Append a line to an open order and recompute the order total.
     *
     * A menu line (with an optional `modifiers[]`) is priced server-side from
     * the menu item base plus modifier deltas; an ad-hoc line uses the typed
     * price. Chosen modifiers are snapshotted on the line.
     *
     * @param  array<string, mixed>  $data
     */
    public function addLine(CafeOrder $order, array $data): CafeOrderLine
    {
        return DB::connection('company')->transaction(function () use ($order, $data): CafeOrderLine {
            if (! $order->isOpen()) {
                throw ValidationException::withMessages([
                    'order_id' => ['Lines can only be added to an open order.'],
                ]);
            }

            $selection = $this->menu->resolveLineSelection(
                isset($data['menu_item_id']) && $data['menu_item_id'] !== null ? (int) $data['menu_item_id'] : null,
                array_values((array) ($data['modifiers'] ?? [])),
                isset($data['item_id']) && $data['item_id'] !== null ? (int) $data['item_id'] : null,
                isset($data['description']) ? (string) $data['description'] : null,
                (int) ($data['unit_price_minor'] ?? 0),
            );

            $quantity = (string) ($data['quantity'] ?? '1');

            $line = CafeOrderLine::query()->create([
                'order_id' => $order->id,
                'item_id' => $selection['item_id'],
                'menu_item_id' => $selection['menu_item_id'],
                'description' => $selection['description'],
                'quantity' => $quantity,
                'base_price_minor' => $selection['base_price_minor'],
                'unit_price_minor' => $selection['unit_price_minor'],
                'amount_minor' => MoneyPrecision::multiplyByQuantity($selection['unit_price_minor'], $quantity),
            ]);

            foreach ($selection['modifiers'] as $modifier) {
                $line->modifiers()->create($modifier);
            }

            $this->kds->attachLine($order, $line);
            $this->recomputeOrderTotal($order);

            return $line->load('modifiers');
        });
    }

    /**
     * Remove a line from an open order and recompute the order total.
     */
    public function removeLine(CafeOrder $order, CafeOrderLine $line): void
    {
        DB::connection('company')->transaction(function () use ($order, $line): void {
            if (! $order->isOpen()) {
                throw ValidationException::withMessages([
                    'order_id' => ['Lines can only be removed from an open order.'],
                ]);
            }

            $line->delete();
            $this->recomputeOrderTotal($order);
        });
    }

    /**
     * Complete an order: recompute its total, post the core POS sale (plus an
     * optional tip bill-sundry), capture tender/split payments, deplete recipe
     * ingredients, and free its table when no other open order remains.
     * Idempotent for an already-completed order.
     *
     * @param  array<string, mixed>  $payload  `tip_minor` and `tenders[]`
     */
    public function completeOrder(CafeOrder $order, array $payload = []): CafeOrder
    {
        return DB::connection('company')->transaction(function () use ($order, $payload): CafeOrder {
            if ($order->status === CafeOrder::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => ['A cancelled order cannot be completed.'],
                ]);
            }

            if ($order->status === CafeOrder::STATUS_COMPLETED) {
                return $order;
            }

            $this->recomputeOrderTotal($order);

            $tipMinor = max(0, (int) ($payload['tip_minor'] ?? 0));
            $order->update(['status' => CafeOrder::STATUS_COMPLETED, 'tip_minor' => $tipMinor]);

            if ($order->sales_document_id === null) {
                $document = $this->postSale($order, $tipMinor);

                if ($document !== null) {
                    $this->settle($document, (array) ($payload['tenders'] ?? []), (int) (auth()->id() ?? 0));
                    $this->recipes->depleteForOrder($order, $this->resolveBranchId(), $this->resolveFiscalYearId());
                }
            }

            if ($order->table_id !== null) {
                $stillOpen = CafeOrder::query()
                    ->where('table_id', $order->table_id)
                    ->where('status', CafeOrder::STATUS_OPEN)
                    ->exists();

                if (! $stillOpen) {
                    CafeTable::query()->whereKey($order->table_id)->update(['status' => CafeTable::STATUS_FREE]);
                }
            }

            return $order->refresh()->load(['lines.modifiers']);
        });
    }

    /**
     * Recompute an order's total from its lines (server-authoritative).
     */
    public function recomputeOrderTotal(CafeOrder $order): int
    {
        $total = (int) CafeOrderLine::query()
            ->where('order_id', $order->id)
            ->sum('amount_minor');

        $order->update(['total_minor' => $total]);

        return $total;
    }

    /**
     * Build a core POS sale from the order lines, attach an optional tip
     * bill-sundry, and post it (stock + ledger). Money lives in cafe tables
     * only until this runs.
     */
    private function postSale(CafeOrder $order, int $tipMinor): ?SalesDocument
    {
        $lines = $order->lines()->with('modifiers')->get();

        if ($lines->isEmpty()) {
            return null;
        }

        $items = $lines->values()->map(fn (CafeOrderLine $line, int $index): array => [
            'line_no' => $index + 1,
            'item_id' => $this->resolveLineItemId($line),
            'item_unit_id' => $this->resolveLineUnitId($line),
            'description' => $this->lineDescription($line),
            'quantity' => (string) $line->quantity,
            'unit_price' => (int) $line->unit_price_minor,
        ])->all();

        $attributes = [
            'sales_document_type_id' => $this->resolveSaleTypeId(),
            'document_date' => now()->toDateString(),
            'branch_id' => $this->resolveBranchId(),
            'is_pos' => true,
            'customer_id' => null,
            'notes' => 'Cafe order '.$order->order_no,
        ];

        if ($tipMinor > 0) {
            $attributes['sundries'] = [[
                'label' => 'Tip',
                'nature' => 'addition',
                'calc_type' => 'flat',
                'amount' => $tipMinor,
            ]];
        }

        $document = $this->salesDocuments->create($attributes, $items, (int) (auth()->id() ?? 0));

        $this->salesPosting->post($document);

        $order->forceFill(['sales_document_id' => (int) $document->id])->save();

        return $document;
    }

    /**
     * Capture tender against the posted sale through the sales payment service.
     *
     * Split bills are multiple tenders; the server requires them to fully settle
     * the sale (they must sum to the document total). An empty tender list keeps
     * the core default: the sale posts as an open receivable.
     *
     * @param  array<int, array<string, mixed>>  $tenders
     */
    private function settle(SalesDocument $document, array $tenders, int $userId): void
    {
        if ($tenders === []) {
            return;
        }

        $total = (int) $document->total_amount;
        $received = 0;

        foreach ($tenders as $tender) {
            $received += (int) ($tender['amount'] ?? 0);
        }

        if ($received !== $total) {
            throw ValidationException::withMessages([
                'tenders' => ["Tenders must sum to the sale total ({$total} minor units); received {$received}."],
            ]);
        }

        $payments = [];

        foreach ($tenders as $tender) {
            $payments[] = $this->salesPayments->create([
                'sales_document_id' => (int) $document->id,
                'amount' => (int) $tender['amount'],
                'tender_amount' => isset($tender['tender_amount']) ? (int) $tender['tender_amount'] : null,
                'payment_method_id' => isset($tender['payment_method_id']) ? (int) $tender['payment_method_id'] : null,
                'payment_type' => $tender['payment_type'] ?? 'cash',
                'reference_number' => $tender['reference_number'] ?? null,
            ], $userId);
        }

        foreach ($payments as $payment) {
            $this->salesPayments->post($payment);
        }
    }

    /**
     * The description a sale line carries: the snapshot name plus the chosen
     * modifiers, so the posted bill item reads completely.
     */
    private function lineDescription(CafeOrderLine $line): ?string
    {
        $modifiers = $line->relationLoaded('modifiers') ? $line->modifiers : $line->modifiers()->get();

        if ($modifiers->isEmpty()) {
            return $line->description;
        }

        $names = $modifiers->pluck('name')->filter()->implode(', ');
        $base = (string) ($line->description ?? '');

        return trim($base === '' ? $names : $base.' ('.$names.')');
    }

    /**
     * The inventory item a line bills against: the line's item, or the shared
     * non-inventory "Cafe Misc" service item for ad-hoc description lines.
     */
    private function resolveLineItemId(CafeOrderLine $line): int
    {
        return $line->item_id !== null ? (int) $line->item_id : $this->miscItemId();
    }

    private function resolveLineUnitId(CafeOrderLine $line): int
    {
        $itemId = $this->resolveLineItemId($line);

        $unitId = ItemUnit::query()
            ->where('item_id', $itemId)
            ->where('is_main', true)
            ->value('id');

        return (int) $unitId;
    }

    /**
     * Resolve (creating on first use) the non-inventory service item used for
     * ad-hoc lines, and its main unit.
     */
    private function miscItemId(): int
    {
        if ($this->miscItemId !== null) {
            return $this->miscItemId;
        }

        $typeId = (int) ItemType::query()->firstOrCreate(
            ['code' => 'service'],
            [
                'name' => 'Service',
                'slug' => 'service',
                'track_inventory' => false,
                'is_physical' => false,
                'pricing_type' => 'simple',
                'is_active' => true,
                'sort_order' => 0,
            ],
        )->id;

        $item = Item::query()->firstOrCreate(
            ['code' => self::MISC_ITEM_CODE],
            [
                'name' => 'Cafe Misc',
                'slug' => 'cafe-misc',
                'item_type_id' => $typeId,
                'track_inventory' => false,
                'is_active' => true,
            ],
        );

        $this->miscUnitId = (int) ItemUnit::query()->firstOrCreate(
            ['item_id' => (int) $item->id, 'is_main' => true],
            [
                'name' => 'Unit',
                'short_name' => 'unit',
                'conversion_factor' => 1,
                'is_active' => true,
                'category' => 'count',
            ],
        )->id;

        return $this->miscItemId = (int) $item->id;
    }

    private function resolveSaleTypeId(): int
    {
        return (int) SalesDocumentType::query()->firstOrCreate(
            ['code' => self::POS_SALE_TYPE_CODE],
            [
                'name' => 'POS Receipt',
                'alias' => 'POS',
                'is_default' => false,
                'is_system' => true,
                'is_active' => true,
            ],
        )->id;
    }

    /**
     * The branch the sale posts stock against: the active branch, else the
     * company's main branch.
     */
    private function resolveBranchId(): ?int
    {
        $branchId = config('tenant.branch_id') ?? Branch::query()->where('is_main', true)->value('id');

        return $branchId !== null ? (int) $branchId : null;
    }

    private function resolveFiscalYearId(): ?int
    {
        $fiscalYearId = config('tenant.fiscal_year_id');

        return $fiscalYearId !== null ? (int) $fiscalYearId : null;
    }
}
