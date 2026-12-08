<?php

declare(strict_types=1);

namespace Ibiz\Modules\Tax\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Tax\Http\Resources\TaxReturnPeriodResource;
use Ibiz\Modules\Tax\Models\TaxReturnPeriod;
use Illuminate\Validation\Rule;

/**
 * Company-tier VAT/TDS return periods (open → filed → locked).
 */
class TaxReturnPeriodController extends ModuleCrudController
{
    protected string $model = TaxReturnPeriod::class;

    protected string $resource = TaxReturnPeriodResource::class;

    protected string $label = 'Tax return period';

    /** @var array<int, string> */
    protected array $searchable = ['period_name', 'return_type'];

    protected array $orderBy = ['start_date_en'];

    /** tax_return_periods carries `status`, not `is_active`. */
    protected bool $supportsActiveFilter = false;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'fiscal_year_id' => ['required', 'integer', Rule::exists(FiscalYear::class, 'id')],
            'period_name' => 'required|string|max:255',
            'period_type' => 'required|string|max:255',
            'start_date_en' => 'required|date',
            'start_date_np' => 'nullable|string|max:255',
            'end_date_en' => 'required|date|after_or_equal:start_date_en',
            'end_date_np' => 'nullable|string|max:255',
            'return_type' => 'required|string|max:255',
            'status' => ['nullable', Rule::in(['open', 'filed', 'locked'])],
            'remarks' => 'nullable|string',
        ];
    }
}
