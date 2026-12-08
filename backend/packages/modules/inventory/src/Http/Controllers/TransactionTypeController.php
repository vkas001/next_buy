<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Inventory\Database\Seeders\TransactionTypeSeeder;
use Ibiz\Modules\Inventory\Http\Resources\TransactionTypeResource;
use Ibiz\Modules\Inventory\Models\Stock\StockTransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class TransactionTypeController extends ModuleCrudController
{
    protected string $model = StockTransactionType::class;

    protected string $resource = TransactionTypeResource::class;

    protected string $label = 'Transaction type';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** stock_transaction_types has no is_active column. */
    protected bool $supportsActiveFilter = false;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'code' => [
                'required', 'string', 'max:50',
                Rule::unique(StockTransactionType::class, 'code')->ignore($id),
            ],
            'name' => 'required|string|max:255',
            'movement_type' => 'required|in:in,out',
            'affects_valuation' => 'boolean',
            'affects_accounting' => 'boolean',
            'description' => 'nullable|string|max:500',
        ];
    }

    protected function isProtected(Model $row): bool
    {
        return in_array((string) $row->getAttribute('code'), array_column(TransactionTypeSeeder::TYPES, 'code'), true);
    }
}
