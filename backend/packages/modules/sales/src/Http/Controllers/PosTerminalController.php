<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Terminal\Terminal;
use App\Models\Tenant\Terminal\TerminalPrintJob;
use App\Models\Tenant\Terminal\TerminalSession;
use Ibiz\Modules\Sales\Http\Requests\StorePosTerminalRequest;
use Ibiz\Modules\Sales\Http\Requests\UpdatePosTerminalRequest;
use Ibiz\Modules\Sales\Http\Resources\SalesTerminalResource;
use Ibiz\Modules\Sales\Http\Resources\TerminalPrintJobResource;
use Ibiz\Modules\Sales\Services\TerminalOpsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Company-active terminals + the POS client surface: terminal registration,
 * heartbeat and the print queue. Polling claims jobs (`queued → printing`);
 * queueing is idempotent by `idempotency_key`.
 */
class PosTerminalController extends Controller
{
    public function __construct(private readonly TerminalOpsService $ops) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Terminal::query()->where('is_active', true);

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        return SalesTerminalResource::collection(
            $query->with('terminalType')->orderBy('name')->get()
        );
    }

    public function show(string $id): SalesTerminalResource
    {
        return new SalesTerminalResource(
            Terminal::query()->with('terminalType')->findOrFail($id)
        );
    }

    /**
     * Registers a terminal. `company_id` is never accepted or written: the
     * terminal lands in the active company's own database via CompanyScoped.
     */
    public function store(StorePosTerminalRequest $request): JsonResponse
    {
        $terminal = Terminal::query()->create($request->validatedWithDefaults());

        return (new SalesTerminalResource($terminal->load('terminalType')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdatePosTerminalRequest $request, string $id): SalesTerminalResource
    {
        $terminal = Terminal::query()->findOrFail($id);
        $terminal->update($request->validatedWithDefaults());

        return new SalesTerminalResource($terminal->fresh()->load('terminalType'));
    }

    public function destroy(string $id): Response
    {
        $terminal = Terminal::query()->findOrFail($id);

        $hasUnclosedSession = $terminal->sessions()
            ->whereIn('status', TerminalSession::NON_CLOSED_STATUSES)
            ->exists();

        if ($hasUnclosedSession) {
            throw ValidationException::withMessages([
                'id' => ['Close the open terminal session before deleting this terminal.'],
            ]);
        }

        $terminal->delete();

        return response()->noContent();
    }

    public function heartbeat(Request $request, string $id): JsonResponse
    {
        $terminal = Terminal::query()->findOrFail($id);

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:40'],
            'cpu_usage' => ['nullable', 'numeric', 'between:0,100'],
            'memory_usage' => ['nullable', 'numeric', 'between:0,100'],
            'disk_usage' => ['nullable', 'numeric', 'between:0,100'],
            'battery_level' => ['nullable', 'numeric', 'between:0,100'],
            'ip_address' => ['nullable', 'string', 'max:45'],
            'additional_data' => ['nullable', 'array'],
        ]);

        $this->ops->heartbeat($terminal, $validated);

        return response()->json([
            'success' => true,
            'data' => [
                'terminal_id' => $terminal->id,
                'status' => $terminal->status,
                'last_heartbeat_at' => $terminal->last_heartbeat_at?->toISOString(),
            ],
        ], 201);
    }

    public function queuePrint(Request $request, string $id): JsonResponse
    {
        $terminal = Terminal::query()->findOrFail($id);

        $validated = $request->validate([
            'job_type' => ['required', 'string', 'max:40'],
            'content' => ['nullable', 'string'],
            'priority' => ['nullable', 'integer'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $job = $this->ops->queuePrint($terminal, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Print job queued',
            'data' => (new TerminalPrintJobResource($job))->resolve(),
        ], $job->wasRecentlyCreated ? 201 : 200);
    }

    public function printJobs(Request $request, string $id): JsonResponse
    {
        $terminal = Terminal::query()->findOrFail($id);
        $limit = min(50, max(1, (int) $request->input('limit', 10)));

        $jobs = $this->ops->claim($terminal, $limit);

        return response()->json([
            'success' => true,
            'data' => TerminalPrintJobResource::collection($jobs)->resolve(),
        ]);
    }

    public function completePrintJob(Request $request, string $jobId): JsonResponse
    {
        $job = TerminalPrintJob::query()->findOrFail($jobId);
        $validated = $request->validate(['pages' => ['nullable', 'integer', 'min:0']]);

        $job = $this->ops->complete($job, $validated['pages'] ?? null);

        return response()->json(['success' => true, 'data' => (new TerminalPrintJobResource($job))->resolve()]);
    }

    public function failPrintJob(Request $request, string $jobId): JsonResponse
    {
        $job = TerminalPrintJob::query()->findOrFail($jobId);
        $validated = $request->validate(['error' => ['required', 'string', 'max:500']]);

        $job = $this->ops->fail($job, $validated['error']);

        return response()->json(['success' => true, 'data' => (new TerminalPrintJobResource($job))->resolve()]);
    }
}
