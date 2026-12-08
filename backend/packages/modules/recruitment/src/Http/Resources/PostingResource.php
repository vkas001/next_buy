<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Http\Resources;

use Ibiz\Modules\Recruitment\Models\RecJobPosting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecJobPosting */
class PostingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'requisition_id' => $this->requisition_id,
            'title' => $this->title,
            'channel' => $this->channel,
            'external_url' => $this->external_url,
            'status' => $this->status,
            'published_at' => $this->published_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
