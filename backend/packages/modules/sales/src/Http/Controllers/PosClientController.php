<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Terminal\Terminal;
use App\Models\Tenant\Terminal\TerminalPrintJob;
use Ibiz\Modules\Sales\Http\Resources\TerminalPrintJobResource;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Services\PosMenuService;
use Ibiz\Modules\Sales\Services\PosReceiptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * The external POS client contract (D18): the sellable menu, and receipt/print
 * rendering. Both are terminal-operated and remain server-authoritative — the
 * client never computes price, tax or totals.
 */
class PosClientController extends Controller
{
    public function __construct(
        private readonly PosMenuService $menu,
        private readonly PosReceiptService $receipts,
    ) {}

    public function menu(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'price_tier_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'items' => $this->menu->build(
                    $validated['price_tier_id'] ?? null,
                    $validated['branch_id'] ?? null,
                    $validated['search'] ?? null,
                ),
            ],
        ]);
    }

    public function printDocument(Request $request, string $id): JsonResponse
    {
        $document = SalesDocument::query()->with(['items', 'salesDocumentType'])->findOrFail($id);

        $validated = $request->validate([
            'terminal_id' => ['required', 'integer'],
            'template' => ['nullable', 'string', 'max:40'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $terminal = Terminal::query()->findOrFail($validated['terminal_id']);

        $content = $this->receipts->render($document, $validated['template'] ?? 'receipt');

        // Idempotent enqueue (R31): a retried print never double-prints.
        $key = $validated['idempotency_key'] ?? null;

        $job = $key
            ? TerminalPrintJob::query()->where('idempotency_key', $key)->first()
            : null;

        if (! $job) {
            $job = TerminalPrintJob::query()->create([
                'terminal_id' => $terminal->id,
                'job_type' => 'sales_receipt',
                'idempotency_key' => $key,
                'content' => $content,
                'status' => 'queued',
                'priority' => 0,
                'queued_at' => now(),
                'created_by' => auth()->id(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Print job queued',
            'data' => (new TerminalPrintJobResource($job))->resolve(),
        ], $job->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * A lightweight capability probe a POS client uses to discover what the
     * backend supports before rendering its own UI.
     */
    public function capabilities(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'menu' => true,
                'print' => Schema::connection('company')->hasTable('terminal_print_jobs'),
                'idempotent_writes' => true,
                'server_authoritative_totals' => true,
            ],
        ]);
    }
}
