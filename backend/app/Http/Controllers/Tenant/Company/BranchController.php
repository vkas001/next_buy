<?php

namespace App\Http\Controllers\Tenant\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Company\StoreBranchRequest;
use App\Http\Requests\Tenant\Company\UpdateBranchRequest;
use App\Http\Resources\BranchResource;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

class BranchController extends Controller
{
    /**
     * List all branches for a company.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Branch::query();

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $branches = $query->orderBy('name')->get();

        return BranchResource::collection($branches);
    }

    /**
     * Store a new branch.
     */
    public function store(StoreBranchRequest $request): JsonResponse
    {
        try {
            $branch = Branch::create($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Branch created successfully',
                'data' => new BranchResource($branch),
            ], 201);
        } catch (UniqueConstraintViolationException $e) {
            Log::error('Failed to create branch', ['error' => $e->getMessage()]);

            return $this->duplicateNameResponse();
        } catch (\Throwable $e) {
            Log::error('Failed to create branch', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create branch: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show a specific branch.
     */
    public function show(string $id): BranchResource
    {
        $branch = Branch::findOrFail($id);

        return new BranchResource($branch);
    }

    /**
     * Update a branch.
     */
    public function update(UpdateBranchRequest $request, string $id): JsonResponse
    {
        $branch = Branch::findOrFail($id);

        try {
            $branch->update($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Branch updated successfully',
                'data' => new BranchResource($branch),
            ]);
        } catch (UniqueConstraintViolationException $e) {
            Log::error('Failed to update branch', ['branch_id' => $id, 'error' => $e->getMessage()]);

            return $this->duplicateNameResponse();
        } catch (\Throwable $e) {
            Log::error('Failed to update branch', ['branch_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update branch: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a branch.
     */
    public function destroy(string $id): JsonResponse
    {
        $branch = Branch::findOrFail($id);

        try {
            $branch->delete();

            return response()->json([
                'success' => true,
                'message' => 'Branch deleted successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete branch', ['branch_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete branch: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * 422 response for a branch name that already exists (in the company DB).
     */
    private function duplicateNameResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'A branch with this name already exists.',
            'errors' => [
                'name' => ['A branch with this name already exists.'],
            ],
        ], 422);
    }
}
