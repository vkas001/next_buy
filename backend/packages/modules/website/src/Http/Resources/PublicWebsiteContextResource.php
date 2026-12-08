<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public website context — the resolved company identity plus the website
 * shell state the frontend needs during boot (plan §5.3).
 *
 * The payload is assembled server-side by the resolver; this resource only
 * shapes it. It carries the resolved company id intentionally (the contract
 * requires it) and never exposes tenant identifiers, audit fields, or any
 * other company's data.
 *
 * @property array{realm: string, company: array<string, mixed>, website: array<string, mixed>} $resource
 */
class PublicWebsiteContextResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'realm' => $this->resource['realm'],
            'company' => $this->resource['company'],
            'website' => $this->resource['website'],
        ];
    }
}
