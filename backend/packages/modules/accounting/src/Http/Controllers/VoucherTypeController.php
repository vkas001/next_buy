<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Accounting\Database\Seeders\VoucherTypeSeeder;
use Ibiz\Modules\Accounting\Http\Resources\VoucherTypeResource;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class VoucherTypeController extends ModuleCrudController
{
    protected string $model = VoucherType::class;

    protected string $resource = VoucherTypeResource::class;

    protected string $label = 'Voucher type';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:255',
            'code' => [
                'required', 'string', 'max:20',
                Rule::unique(VoucherType::class, 'code')->ignore($id),
            ],
            'affects_inventory' => 'nullable|in:yes,no',
            'affects_accounting' => 'nullable|in:yes,no',
            'document_template_id' => 'nullable|integer',
            'is_active' => 'boolean',
        ];
    }

    protected function isProtected(Model $row): bool
    {
        return in_array((string) $row->getAttribute('code'), array_column(VoucherTypeSeeder::TYPES, 'code'), true);
    }
}
