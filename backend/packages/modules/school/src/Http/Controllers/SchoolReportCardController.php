<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\School\Models\SchoolExamination;
use Ibiz\Modules\School\Services\SchoolReportCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Printable report cards for an examination: computed marks, grades, ranks and
 * attendance (`GET examinations/{id}/report-cards`).
 */
class SchoolReportCardController extends Controller
{
    public function __construct(private readonly SchoolReportCardService $service) {}

    public function forExamination(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'section_id' => ['nullable', 'integer'],
        ]);

        $examination = SchoolExamination::query()
            ->with('gradingScheme.bands')
            ->findOrFail($id);

        $payload = $this->service->forExamination(
            $examination,
            isset($validated['section_id']) ? (int) $validated['section_id'] : null,
        );

        return response()->json([
            'success' => true,
            'data' => $payload,
        ]);
    }
}
