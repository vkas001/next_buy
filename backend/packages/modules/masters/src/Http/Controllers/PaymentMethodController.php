<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Masters\Http\Resources\PaymentMethodResource;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Ibiz\Modules\Masters\Services\PaymentMethodService;
use Illuminate\Database\Eloquent\Model;

class PaymentMethodController extends ModuleCrudController
{
    protected string $model = PaymentMethod::class;

    protected string $resource = PaymentMethodResource::class;

    protected string $label = 'Payment method';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    public function __construct(protected PaymentMethodService $paymentMethodService) {}

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return $this->paymentMethodService->rules($id);
    }

    protected function isProtected(Model $row): bool
    {
        return $this->paymentMethodService->isProtected($row);
    }
}
