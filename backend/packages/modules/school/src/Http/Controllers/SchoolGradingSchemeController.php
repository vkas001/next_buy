<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolGradingSchemeResource;
use Ibiz\Modules\School\Models\SchoolGradingScheme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Grading schemes: the scheme row plus its percentage bands, saved together.
 */
class SchoolGradingSchemeController extends ModuleCrudController
{
    protected string $model = SchoolGradingScheme::class;

    protected string $resource = SchoolGradingSchemeResource::class;

    protected string $label = 'Grading scheme';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['bands'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(SchoolGradingScheme::class, 'code')->ignore($id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'bands' => ['required', 'array', 'min:1'],
            'bands.*.min_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'bands.*.max_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'bands.*.gpa' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'bands.*.letter' => ['required', 'string', 'max:10'],
            'bands.*.remark' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());
        $this->assertBandsOrdered($validated['bands']);
        $bands = $validated['bands'];
        unset($validated['bands']);

        $scheme = SchoolGradingScheme::query()->create($validated);
        $this->syncBands($scheme, $bands);
        $scheme->load($this->with);

        return $this->respond($scheme, 201, $this->label.' created successfully');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $scheme = SchoolGradingScheme::query()->findOrFail($id);
        $validated = $request->validate($this->rules((int) $id));
        $this->assertBandsOrdered($validated['bands']);
        $bands = $validated['bands'];
        unset($validated['bands']);

        $scheme->update($validated);
        $this->syncBands($scheme, $bands);
        $scheme->refresh()->load($this->with);

        return $this->respond($scheme, 200, $this->label.' updated successfully');
    }

    /**
     * Each band's max must not be below its min.
     *
     * @param  array<int, array<string, mixed>>  $bands
     */
    private function assertBandsOrdered(array $bands): void
    {
        foreach ($bands as $band) {
            if ((float) $band['max_percent'] < (float) $band['min_percent']) {
                throw ValidationException::withMessages([
                    'bands' => ['A band\'s maximum percentage cannot be below its minimum.'],
                ]);
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $bands
     */
    private function syncBands(SchoolGradingScheme $scheme, array $bands): void
    {
        $scheme->bands()->delete();

        foreach (array_values($bands) as $index => $band) {
            try {
                $scheme->bands()->create([
                    'min_percent' => $band['min_percent'],
                    'max_percent' => $band['max_percent'],
                    'gpa' => $band['gpa'] ?? null,
                    'letter' => $band['letter'],
                    'remark' => $band['remark'] ?? null,
                    'sort_order' => $index,
                ]);
            } catch (\Throwable $e) {
                Log::error('Failed to persist grading band', ['error' => $e->getMessage()]);
            }
        }
    }
}
