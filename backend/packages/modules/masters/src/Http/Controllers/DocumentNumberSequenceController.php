<?php

namespace Ibiz\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Masters\Http\Requests\StoreDocumentNumberSequenceRequest;
use Ibiz\Modules\Masters\Http\Requests\UpdateDocumentNumberSequenceRequest;
use Ibiz\Modules\Masters\Http\Resources\DocumentNumberSequenceResource;
use Ibiz\Modules\Masters\Models\DocumentNumberEvent;
use Ibiz\Modules\Masters\Models\DocumentNumberSequence;
use Ibiz\Modules\Masters\Models\NumberingType;
use Ibiz\Modules\Masters\Services\DocumentNumberSequenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Document number sequence configuration (company database).
 *
 * The catalog of numberable document types comes from module manifests
 * (`payloads/numbering.yaml`) — `types()` exposes it so the UI is data-driven
 * and never hardcodes document families.
 */
class DocumentNumberSequenceController extends Controller
{
    public function __construct(
        protected DocumentNumberSequenceService $documentNumberSequenceService
    ) {}

    /**
     * List configured sequences for the company.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = [];

        foreach (['branch_id', 'terminal_id', 'fiscal_year_id'] as $column) {
            if ($request->has($column)) {
                $filters[$column] = $request->input($column);
            }
        }

        if ($request->filled('numbering_type_key')) {
            $filters['numbering_type_key'] = $request->input('numbering_type_key');
        }

        return DocumentNumberSequenceResource::collection(
            $this->documentNumberSequenceService->listing($filters)
        );
    }

    /**
     * The numbering type catalog registered by installed modules.
     */
    public function types(): JsonResponse
    {
        $types = $this->documentNumberSequenceService->types()->map(fn (NumberingType $type): array => [
            'key' => $type->key,
            'label' => $type->label,
            'module_key' => $type->module_key,
            'scopes' => $type->scopes,
            'series' => $type->seriesDefinitions(),
            'required' => (bool) $type->required,
            'default_format' => $type->default_format,
            'default_padding' => (int) $type->default_padding,
            'reset_period' => $type->reset_period,
        ]);

        return response()->json(['success' => true, 'data' => $types]);
    }

    /**
     * Issuance ledger + gaps for a sequence (Annex 5 / audit view).
     */
    public function ledger(string $id): JsonResponse
    {
        $sequence = DocumentNumberSequence::query()
            ->with(['numberingType', 'branch', 'terminal', 'fiscalYear'])
            ->findOrFail($id);

        $ledger = $this->documentNumberSequenceService->ledger($sequence);

        return response()->json([
            'success' => true,
            'data' => [
                'sequence' => new DocumentNumberSequenceResource($sequence),
                'issued_count' => $ledger['issued_count'],
                'next_number' => $ledger['next_number'],
                'gaps' => $ledger['gaps'],
                'gaps_truncated' => $ledger['gaps_truncated'],
                'events' => $ledger['events']->map(fn (DocumentNumberEvent $event): array => [
                    'id' => $event->id,
                    'number_value' => (int) $event->number_value,
                    'invoice_number' => $event->invoice_number,
                    'status' => $event->status,
                    'refund_of' => $event->refund_of,
                    'document_type' => $event->document_type,
                    'document_id' => $event->document_id,
                    'issued_at' => $event->issued_at?->toISOString(),
                ])->values(),
            ],
        ]);
    }

    /**
     * Store a new document number sequence.
     */
    public function store(StoreDocumentNumberSequenceRequest $request): JsonResponse
    {
        try {
            $sequence = $this->documentNumberSequenceService->create($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Document number sequence created',
                'data' => new DocumentNumberSequenceResource(
                    $sequence->load(['numberingType', 'branch', 'terminal', 'fiscalYear'])
                ),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create document number sequence', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Document number sequence could not be created.',
            ], 500);
        }
    }

    /**
     * Show a specific document number sequence.
     */
    public function show(string $id): DocumentNumberSequenceResource
    {
        $sequence = DocumentNumberSequence::query()
            ->with(['numberingType', 'branch', 'terminal', 'fiscalYear'])
            ->withCount('events')
            ->findOrFail($id);

        return new DocumentNumberSequenceResource($sequence);
    }

    /**
     * Update a document number sequence.
     */
    public function update(UpdateDocumentNumberSequenceRequest $request, string $id): JsonResponse
    {
        $sequence = DocumentNumberSequence::findOrFail($id);

        try {
            $sequence = $this->documentNumberSequenceService->update($sequence, $request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Document number sequence updated',
                'data' => new DocumentNumberSequenceResource(
                    $sequence->load(['numberingType', 'branch', 'terminal', 'fiscalYear'])
                ),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update document number sequence', ['sequence_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Document number sequence could not be updated.',
            ], 500);
        }
    }

    /**
     * Delete a document number sequence.
     */
    public function destroy(string $id): JsonResponse
    {
        $sequence = DocumentNumberSequence::findOrFail($id);

        try {
            $this->documentNumberSequenceService->delete($sequence);

            return response()->json([
                'success' => true,
                'message' => 'Document number sequence deleted',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete document number sequence', ['sequence_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Document number sequence could not be deleted.',
            ], 500);
        }
    }
}
