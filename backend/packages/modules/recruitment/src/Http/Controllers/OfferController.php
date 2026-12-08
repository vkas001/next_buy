<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Recruitment\Http\Resources\OfferResource;
use Ibiz\Modules\Recruitment\Models\RecApplicant;
use Ibiz\Modules\Recruitment\Models\RecJobRequisition;
use Ibiz\Modules\Recruitment\Models\RecOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OfferController extends ModuleCrudController
{
    protected string $model = RecOffer::class;

    protected string $resource = OfferResource::class;

    protected string $label = 'Offer';

    /** @var array<int, string> */
    protected array $searchable = ['compensation_summary'];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = true;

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
            'requisition_id' => ['nullable', 'integer', Rule::exists(RecJobRequisition::class, 'id')],
            'compensation_summary' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(RecOffer::STATUSES)],
            'offered_on' => ['nullable', 'date'],
            'responded_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ];
    }
}
