<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant\Ird;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Ird\IrdBill;
use App\Services\Ird\IrdBillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * IRD register (Nepal e-billing) — a read-only, immutable fiscal register of
 * posted/cancelled invoices with a live CBMS sync-status overlay. See
 * v2-ird-design.md §2/§4. `refresh` is admin-only and rate-limited.
 */
class IrdBillController extends Controller
{
    public function __construct(private readonly IrdBillService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'fiscal_year' => ['nullable', 'string'],
            'bill_no' => ['nullable', 'string'],
            'customer_name' => ['nullable', 'string'],
            'customer_pan' => ['nullable', 'string'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'sync_status' => ['nullable', 'in:synced,failed,not_synced'],
            'is_printed' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $page = IrdBill::query()
            ->invoiceFilter($filters)
            ->orderByDesc('bill_date')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 50));

        $items = collect($page->items())->map(fn (IrdBill $bill): array => $this->present($bill));

        if (isset($filters['sync_status'])) {
            $items = $items->where('sync_status', $filters['sync_status'])->values();
        }

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function show(string $billNo): JsonResponse
    {
        $bill = IrdBill::query()->where('bill_no', $billNo)->firstOrFail();

        return response()->json(['success' => true, 'data' => $this->present($bill)]);
    }

    public function summary(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'fiscal_year' => ['nullable', 'string'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $bills = IrdBill::query()->invoiceFilter($filters)->get();
        $statuses = $bills->map(fn (IrdBill $bill): string => $this->service->syncStatus($bill))->countBy();

        return response()->json([
            'success' => true,
            'data' => [
                'count' => $bills->count(),
                'total_amount' => (int) $bills->sum('total_amount'),
                'tax_amount' => (int) $bills->sum('tax_amount'),
                'synced' => (int) ($statuses['synced'] ?? 0),
                'failed' => (int) ($statuses['failed'] ?? 0),
                'not_synced' => (int) ($statuses['not_synced'] ?? 0),
            ],
        ]);
    }

    public function fiscalYears(): JsonResponse
    {
        $years = IrdBill::query()
            ->whereNotNull('fiscal_year')
            ->distinct()
            ->orderBy('fiscal_year')
            ->pluck('fiscal_year')
            ->values();

        return response()->json(['success' => true, 'data' => $years]);
    }

    public function refresh(): JsonResponse
    {
        $materialized = $this->service->refresh();

        return response()->json([
            'success' => true,
            'message' => 'IRD register refreshed.',
            'data' => ['materialized' => $materialized],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(IrdBill $bill): array
    {
        return [
            'id' => (int) $bill->id,
            'bill_no' => $bill->bill_no,
            'fiscal_year' => $bill->fiscal_year,
            'branch_id' => $bill->branch_id !== null ? (int) $bill->branch_id : null,
            'customer_name' => $bill->customer_name,
            'customer_pan' => $bill->customer_pan,
            'bill_date' => $bill->bill_date?->format('Y-m-d'),
            'amount' => (int) $bill->amount,
            'discount' => (int) $bill->discount,
            'taxable_amount' => (int) $bill->taxable_amount,
            'tax_amount' => (int) $bill->tax_amount,
            'total_amount' => (int) $bill->total_amount,
            'is_bill_printed' => (bool) $bill->is_bill_printed,
            'is_bill_active' => (bool) $bill->is_bill_active,
            'sync_status' => $this->service->syncStatus($bill),
        ];
    }
}
