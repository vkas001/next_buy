<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Terminal\TerminalSession;
use Ibiz\Modules\Sales\Http\Requests\CloseTerminalSessionRequest;
use Ibiz\Modules\Sales\Http\Requests\OpenTerminalSessionRequest;
use Ibiz\Modules\Sales\Http\Requests\RecordTerminalSaleRequest;
use Ibiz\Modules\Sales\Http\Resources\SalesDocumentResource;
use Ibiz\Modules\Sales\Http\Resources\SalesPaymentResource;
use Ibiz\Modules\Sales\Http\Resources\SalesSessionResource;
use Ibiz\Modules\Sales\Services\TerminalSessionService;
use Ibiz\Modules\Sales\Services\ZReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * POS terminal session lifecycle: open, record sale, suspend/resume, close.
 */
class PosSessionController extends Controller
{
    public function __construct(
        protected TerminalSessionService $service,
        protected ZReportService $zReports,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = TerminalSession::query()->with('terminal');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('terminal_id')) {
            $query->where('terminal_id', $request->integer('terminal_id'));
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return SalesSessionResource::collection(
            $query->orderByDesc('id')->paginate($perPage)
        );
    }

    public function show(string $id): SalesSessionResource
    {
        return new SalesSessionResource(
            $this->findSession($id, ['terminal', 'sales', 'cashCounts', 'paymentCounts'])
        );
    }

    public function open(OpenTerminalSessionRequest $request): JsonResponse
    {
        $session = $this->service->open(
            (int) $request->validated('terminal_id'),
            (int) $request->validated('opening_cash'),
            $request->validated('notes'),
            (int) $request->user()->id,
        );

        return (new SalesSessionResource($session))->response()->setStatusCode(201);
    }

    public function close(CloseTerminalSessionRequest $request, string $id): SalesSessionResource
    {
        return new SalesSessionResource(
            $this->service->close(
                $this->findSession($id),
                $request->validated(),
                (int) $request->user()->id,
            )
        );
    }

    public function suspend(string $id): SalesSessionResource
    {
        return new SalesSessionResource(
            $this->service->suspend($this->findSession($id))
        );
    }

    public function resume(string $id): SalesSessionResource
    {
        return new SalesSessionResource(
            $this->service->resume($this->findSession($id))
        );
    }

    /**
     * Z-Report: read-only reconciliation of the session's posted sales and
     * payments (tenders by type, voids/returns, tax summary, cash variance).
     */
    public function zReport(string $id): JsonResponse
    {
        $session = $this->findSession($id, ['terminal']);

        return response()->json(['data' => $this->zReports->forSession($session)]);
    }

    /**
     * Create + post a POS sale, then record it against the session.
     */
    public function recordSale(RecordTerminalSaleRequest $request, string $id): JsonResponse
    {
        $session = $this->findSession($id);
        $data = $request->validated();

        $items = $data['items'];
        $payment = [
            'payment_type' => $data['payment_type'],
            'amount' => $data['amount'],
            'payment_method_id' => $data['payment_method_id'] ?? null,
            'tender_amount' => $data['tender_amount'] ?? null,
            'reference_number' => $data['reference_number'] ?? null,
        ];

        unset(
            $data['items'],
            $data['payment_type'],
            $data['amount'],
            $data['payment_method_id'],
            $data['tender_amount'],
            $data['reference_number'],
        );

        $result = $this->service->recordSale(
            $session,
            $data,
            $items,
            $payment,
            (int) $request->user()->id,
        );

        return response()->json([
            'data' => [
                'document' => (new SalesDocumentResource($result['document']))->resolve(),
                'payment' => (new SalesPaymentResource($result['payment']))->resolve(),
                'session' => (new SalesSessionResource($result['session']))->resolve(),
            ],
        ], 201);
    }

    /**
     * @param  array<int, string>  $relations
     */
    private function findSession(string $id, array $relations = ['terminal']): TerminalSession
    {
        return TerminalSession::query()->with($relations)->findOrFail($id);
    }
}
