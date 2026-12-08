<?php

namespace Ibiz\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Masters\Http\Requests\PreviewDocumentTemplateRequest;
use Ibiz\Modules\Masters\Http\Requests\RenderDocumentTemplateRequest;
use Ibiz\Modules\Masters\Http\Requests\StoreDocumentTemplateRequest;
use Ibiz\Modules\Masters\Http\Requests\UpdateDocumentTemplateRequest;
use Ibiz\Modules\Masters\Http\Resources\DocumentTemplateResource;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Ibiz\Modules\Masters\Services\DocumentRenderService;
use Ibiz\Modules\Masters\Services\DocumentTemplateService;
use Ibiz\Modules\Masters\Support\DocumentTemplateSampleData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Document templates CRUD (company database).
 *
 * Thin by design: validation in Form Requests, listing/lifecycle in
 * DocumentTemplateService, rendering in DocumentRenderService, serialization
 * in DocumentTemplateResource. Default template bootstrapping stays in
 * DocumentTemplateSetupService.
 */
class DocumentTemplateController extends Controller
{
    public function __construct(
        protected DocumentTemplateService $documentTemplateService,
        protected DocumentRenderService $documentRenderService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return DocumentTemplateResource::collection(
            $this->documentTemplateService->listing([
                'search' => $request->query('search'),
                'is_default' => $request->filled('is_default') ? $request->boolean('is_default') : null,
                'per_page' => $request->input('per_page', 20),
            ])
        );
    }

    public function show(string $id): DocumentTemplateResource
    {
        return new DocumentTemplateResource(DocumentTemplate::findOrFail($id));
    }

    public function placeholders(RenderDocumentTemplateRequest $request): JsonResponse
    {
        $sample = $request->validated()['sample'] ?? DocumentTemplateSampleData::DEFAULT_KEY;

        return response()->json([
            'success' => true,
            'data' => [
                'samples' => $this->documentRenderService->sampleDatasets(),
                'groups' => $this->documentRenderService->placeholderGroups(),
                'sample_data' => $this->documentRenderService->sampleData($sample),
            ],
        ]);
    }

    public function preview(PreviewDocumentTemplateRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $sample = $validated['sample'];

        $html = $this->documentRenderService->renderParts(
            (string) ($validated['header_template'] ?? ''),
            (string) $validated['body_template'],
            (string) ($validated['footer_template'] ?? ''),
            (array) ($validated['config'] ?? []),
            $this->documentRenderService->sampleData($sample),
        );

        return response()->json([
            'success' => true,
            'data' => [
                'html' => $html,
                'output' => 'html',
                'sample' => $sample,
            ],
        ]);
    }

    public function render(RenderDocumentTemplateRequest $request, string $id): JsonResponse
    {
        $sample = $request->validated()['sample'] ?? DocumentTemplateSampleData::DEFAULT_KEY;
        $template = DocumentTemplate::findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => [
                'html' => $this->documentRenderService->renderHtml($template, [], $sample),
                'output' => 'html',
                'sample' => $sample,
            ],
        ]);
    }

    public function store(StoreDocumentTemplateRequest $request): JsonResponse
    {
        try {
            $template = $this->documentTemplateService->create($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Document template created',
                'data' => new DocumentTemplateResource($template),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create document template', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Document template could not be created.',
            ], 500);
        }
    }

    public function update(UpdateDocumentTemplateRequest $request, string $id): JsonResponse
    {
        $template = DocumentTemplate::findOrFail($id);

        try {
            $template = $this->documentTemplateService->update($template, $request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Document template updated',
                'data' => new DocumentTemplateResource($template),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update document template', ['template_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Document template could not be updated.',
            ], 500);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        $template = DocumentTemplate::findOrFail($id);

        try {
            $this->documentTemplateService->delete($template);

            return response()->json([
                'success' => true,
                'message' => 'Document template deleted',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete document template', ['template_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Document template could not be deleted.',
            ], 500);
        }
    }
}
