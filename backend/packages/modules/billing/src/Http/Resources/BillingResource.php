<?php

declare(strict_types=1);

namespace Ibiz\Modules\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Thin resource for billing reference entities — serializes the model's
 * attributes (loaded relations are appended by the model).
 */
class BillingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->toArray();
    }
}
