<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolGradingSchemeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'description' => $this->description,
            'is_active' => (bool) $this->is_active,
            'bands' => $this->whenLoaded('bands', fn () => $this->bands->map(fn ($band): array => [
                'id' => $band->id,
                'min_percent' => (float) $band->min_percent,
                'max_percent' => (float) $band->max_percent,
                'gpa' => $band->gpa !== null ? (float) $band->gpa : null,
                'letter' => $band->letter,
                'remark' => $band->remark,
            ])->all()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
