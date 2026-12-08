<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolSubjectResource;
use Ibiz\Modules\School\Models\SchoolSubject;
use Illuminate\Validation\Rule;

class SchoolSubjectController extends ModuleCrudController
{
    protected string $model = SchoolSubject::class;

    protected string $resource = SchoolSubjectResource::class;

    protected string $label = 'Subject';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(SchoolSubject::class, 'code')->ignore($id)],
            'is_active' => ['boolean'],
        ];
    }
}
