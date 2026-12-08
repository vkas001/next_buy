<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps the posting result from PurchaseBillPostingService::post().
 */
class PurchaseBillPostingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{message: string, posting: array<string, mixed>} $result */
        $result = $this->resource;

        return [
            'message' => $result['message'],
            'posting' => $result['posting'],
        ];
    }
}
