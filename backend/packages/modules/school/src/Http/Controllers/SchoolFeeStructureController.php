<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\School\Http\Resources\SchoolFeeStructureResource;
use Ibiz\Modules\School\Models\SchoolAcademicYear;
use Ibiz\Modules\School\Models\SchoolClass;
use Ibiz\Modules\School\Models\SchoolFeeHead;
use Ibiz\Modules\School\Models\SchoolFeeStructure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Fee structures: create with a set of fee-head lines; totals are the sum of
 * the lines (server-computed, never a client figure).
 */
class SchoolFeeStructureController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = SchoolFeeStructure::query()->with('lines.feeHead');

        if ($request->filled('class_id')) {
            $query->where('class_id', (int) $request->input('class_id'));
        }

        $query->orderBy('name');
        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => SchoolFeeStructureResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $structure = SchoolFeeStructure::query()->with('lines.feeHead')->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new SchoolFeeStructureResource($structure))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'academic_year_id' => ['nullable', 'integer', Rule::exists(SchoolAcademicYear::class, 'id')],
            'class_id' => ['nullable', 'integer', Rule::exists(SchoolClass::class, 'id')],
            'is_active' => ['boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.fee_head_id' => ['required', 'integer', Rule::exists(SchoolFeeHead::class, 'id')],
            'lines.*.amount_minor' => ['required', 'integer', 'min:0'],
        ]);

        $structure = SchoolFeeStructure::query()->create([
            'name' => $validated['name'],
            'academic_year_id' => $validated['academic_year_id'] ?? null,
            'class_id' => $validated['class_id'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        foreach ($validated['lines'] as $line) {
            $structure->lines()->create([
                'fee_head_id' => (int) $line['fee_head_id'],
                'amount_minor' => (int) $line['amount_minor'],
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Fee structure created',
            'data' => (new SchoolFeeStructureResource($structure->load('lines.feeHead')))->resolve(),
        ], 201);
    }

    public function destroy(string $id): JsonResponse
    {
        SchoolFeeStructure::query()->findOrFail($id)->delete();

        return response()->json(['success' => true, 'message' => 'Fee structure deleted']);
    }
}
