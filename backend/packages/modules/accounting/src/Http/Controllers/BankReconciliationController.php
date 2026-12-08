<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Accounting\Http\Resources\BankReconciliationLineResource;
use Ibiz\Modules\Accounting\Http\Resources\BankReconciliationResource;
use Ibiz\Modules\Accounting\Models\BankReconciliation;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Accounting\Services\BankReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Company-tier bank reconciliation surface. Reconciliation is read-only over
 * the existing journal: statement lines are matched to `voucher_details` on the
 * reconciled cash/bank company-account; no ledger rows are written.
 */
class BankReconciliationController extends Controller
{
    public function __construct(private readonly BankReconciliationService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = BankReconciliation::query()->withCount('lines');

        if ($request->filled('company_account_id')) {
            $query->where('company_account_id', (int) $request->input('company_account_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => BankReconciliationResource::collection($query->orderByDesc('id')->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $reconciliation = BankReconciliation::query()->with('lines')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => (new BankReconciliationResource($reconciliation))->resolve(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_account_id' => ['required', 'integer', Rule::exists(CompanyAccount::class, 'id')],
            'bank_account_id' => ['nullable', 'integer', 'min:1'],
            'statement_start_date' => ['required', 'date'],
            'statement_end_date' => ['required', 'date', 'after_or_equal:statement_start_date'],
            'opening_balance' => ['nullable', 'integer'],
            'closing_balance' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string'],
            'factor' => ['nullable', 'integer', 'min:1'],
            'lines' => ['nullable', 'array'],
            'lines.*.date' => ['nullable', 'date'],
            'lines.*.statement_date' => ['nullable', 'date'],
            'lines.*.description' => ['nullable', 'string'],
            'lines.*.reference' => ['nullable', 'string'],
            'lines.*.amount_minor' => ['nullable', 'integer'],
            'lines.*.amount' => ['nullable', 'numeric'],
        ]);

        $reconciliation = $this->service->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Bank reconciliation created',
            'data' => (new BankReconciliationResource($reconciliation))->resolve(),
        ], 201);
    }

    /**
     * Import statement lines from JSON (`lines`) or an uploaded CSV (`file`).
     */
    public function import(Request $request, string $id): JsonResponse
    {
        $reconciliation = BankReconciliation::query()->findOrFail($id);

        $validated = $request->validate([
            'factor' => ['nullable', 'integer', 'min:1'],
            'lines' => ['nullable', 'array'],
            'lines.*.date' => ['nullable', 'date'],
            'lines.*.statement_date' => ['nullable', 'date'],
            'lines.*.description' => ['nullable', 'string'],
            'lines.*.reference' => ['nullable', 'string'],
            'lines.*.amount_minor' => ['nullable', 'integer'],
            'lines.*.amount' => ['nullable', 'numeric'],
            'file' => ['nullable', 'file'],
        ]);

        if ($request->hasFile('file')) {
            $lines = $this->parseCsv((string) file_get_contents((string) $request->file('file')->getRealPath()));

            Validator::make(['lines' => $lines], [
                'lines.*.date' => ['nullable', 'date'],
                'lines.*.amount_minor' => ['nullable', 'integer'],
                'lines.*.amount' => ['nullable', 'numeric'],
            ])->validate();
        } else {
            $lines = $validated['lines'] ?? [];
        }

        $imported = $this->service->importLines($reconciliation, $lines, (int) ($validated['factor'] ?? 100));

        return response()->json([
            'success' => true,
            'message' => "Imported {$imported} statement line(s)",
            'imported' => $imported,
            'data' => (new BankReconciliationResource($reconciliation->load('lines')))->resolve(),
        ], 201);
    }

    public function autoMatch(string $id): JsonResponse
    {
        $reconciliation = BankReconciliation::query()->findOrFail($id);

        try {
            $matched = $this->service->autoMatch($reconciliation);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Matched {$matched} line(s)",
            'matched' => $matched,
            'data' => (new BankReconciliationResource($reconciliation->load('lines')))->resolve(),
        ]);
    }

    public function match(Request $request, string $id, string $lineId): JsonResponse
    {
        $reconciliation = BankReconciliation::query()->findOrFail($id);
        $line = $reconciliation->lines()->findOrFail($lineId);

        $validated = $request->validate([
            'voucher_detail_id' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $line = $this->service->matchLine($reconciliation, $line, (int) $validated['voucher_detail_id']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Statement line matched',
            'data' => (new BankReconciliationLineResource($line))->resolve(),
        ]);
    }

    public function unmatch(string $id, string $lineId): JsonResponse
    {
        $reconciliation = BankReconciliation::query()->findOrFail($id);
        $line = $reconciliation->lines()->findOrFail($lineId);

        $line = $this->service->unmatchLine($line);

        return response()->json([
            'success' => true,
            'message' => 'Statement line unmatched',
            'data' => (new BankReconciliationLineResource($line))->resolve(),
        ]);
    }

    public function statement(string $id): JsonResponse
    {
        $reconciliation = BankReconciliation::query()->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $this->service->statement($reconciliation),
        ]);
    }

    public function complete(string $id): JsonResponse
    {
        $reconciliation = BankReconciliation::query()->findOrFail($id);
        $reconciliation = $this->service->complete($reconciliation, $this->userId());

        return response()->json([
            'success' => true,
            'message' => 'Reconciliation completed',
            'data' => (new BankReconciliationResource($reconciliation))->resolve(),
        ]);
    }

    /**
     * Parse a CSV bank statement into line arrays. A header row is detected when
     * it names `date`, `amount_minor` or `amount`; otherwise the columns are
     * positional: date, description, reference, amount_minor.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parseCsv(string $contents): array
    {
        $contents = trim(str_replace(["\r\n", "\r"], "\n", $contents));

        if ($contents === '') {
            return [];
        }

        $rows = array_map('str_getcsv', explode("\n", $contents));
        $header = array_map(fn ($value): string => strtolower(trim((string) $value)), $rows[0]);
        $hasHeader = in_array('date', $header, true)
            || in_array('amount_minor', $header, true)
            || in_array('amount', $header, true);

        $dataRows = $hasHeader ? array_slice($rows, 1) : $rows;
        $lines = [];

        foreach ($dataRows as $row) {
            if ($row === [] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }

            if ($hasHeader) {
                $mapped = [];
                foreach ($header as $index => $name) {
                    $mapped[$name] = $row[$index] ?? null;
                }

                $lines[] = [
                    'date' => $mapped['date'] ?? $mapped['statement_date'] ?? null,
                    'description' => $mapped['description'] ?? null,
                    'reference' => $mapped['reference'] ?? null,
                    'amount_minor' => $mapped['amount_minor'] ?? null,
                    'amount' => $mapped['amount'] ?? null,
                ];

                continue;
            }

            $lines[] = [
                'date' => $row[0] ?? null,
                'description' => $row[1] ?? null,
                'reference' => $row[2] ?? null,
                'amount_minor' => $row[3] ?? null,
            ];
        }

        return $lines;
    }

    private function userId(): ?int
    {
        $id = Auth::guard('api')->id() ?? Auth::id();

        return $id !== null ? (int) $id : null;
    }
}
