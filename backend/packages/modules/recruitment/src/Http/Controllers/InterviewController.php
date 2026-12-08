<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Recruitment\Http\Resources\InterviewResource;
use Ibiz\Modules\Recruitment\Models\RecApplicant;
use Ibiz\Modules\Recruitment\Models\RecInterview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InterviewController extends ModuleCrudController
{
    protected string $model = RecInterview::class;

    protected string $resource = InterviewResource::class;

    protected string $label = 'Interview';

    /** @var array<int, string> */
    protected array $searchable = ['round'];

    /** @var array<int, string> */
    protected array $orderBy = ['scheduled_at'];

    protected bool $supportsActiveFilter = false;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('applicant_id')) {
            $query->where('applicant_id', (int) $request->input('applicant_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'applicant_id' => ['required', 'integer', Rule::exists(RecApplicant::class, 'id')],
            'round' => ['nullable', 'string', 'max:60'],
            'scheduled_at' => ['nullable', 'date'],
            'mode' => ['nullable', Rule::in(RecInterview::MODES)],
            'interviewer_id' => ['nullable', 'integer', 'min:1'],
            'technical_score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'communication_score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'culture_score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'recommendation' => ['nullable', Rule::in(RecInterview::RECOMMENDATIONS)],
            'comments' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(RecInterview::STATUSES)],
        ];
    }
}
