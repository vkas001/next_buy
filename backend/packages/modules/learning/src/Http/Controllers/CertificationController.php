<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Learning\Http\Resources\CertificationResource;
use Ibiz\Modules\Learning\Models\LearnCertification;
use Ibiz\Modules\Learning\Models\LearnCourse;
use Ibiz\Modules\Learning\Services\LearningService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CertificationController extends ModuleCrudController
{
    protected string $model = LearnCertification::class;

    protected string $resource = CertificationResource::class;

    protected string $label = 'Certification';

    /** @var array<int, string> */
    protected array $searchable = ['title', 'certificate_no'];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = true;

    public function __construct(private readonly LearningService $service) {}

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('hrm_employee_id')) {
            $query->where('hrm_employee_id', (int) $request->input('hrm_employee_id'));
        }

        if ($request->filled('course_id')) {
            $query->where('course_id', (int) $request->input('course_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
    }

    /**
     * Renew a certification (reactivate + push expiry out).
     */
    public function renew(Request $request, string $id): JsonResponse
    {
        $certification = LearnCertification::query()->findOrFail($id);

        $validated = $request->validate([
            'expires_on' => ['nullable', 'date'],
        ]);

        $certification = $this->service->renewCertification($certification, $validated['expires_on'] ?? null);

        return $this->respond($certification, 200, 'Certification renewed successfully');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'hrm_employee_id' => ['nullable', 'integer', 'min:1'],
            'course_id' => ['nullable', 'integer', Rule::exists(LearnCourse::class, 'id')],
            'title' => ['required', 'string', 'max:255'],
            'certificate_no' => ['nullable', 'string', 'max:60'],
            'issued_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date'],
            'renewal_required' => ['boolean'],
            'renewed_on' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(LearnCertification::STATUSES)],
            'is_active' => ['boolean'],
        ];
    }
}
