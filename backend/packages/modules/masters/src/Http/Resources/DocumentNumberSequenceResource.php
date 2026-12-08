<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentNumberSequenceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = $this->whenLoaded('numberingType');
        $branch = $this->whenLoaded('branch');
        $terminal = $this->whenLoaded('terminal');
        $fiscalYear = $this->whenLoaded('fiscalYear');

        return [
            'id' => $this->id,
            'numbering_type_id' => $this->numbering_type_id,
            'numbering_type_key' => $type?->key,
            'numbering_type_label' => $type?->label,
            'numbering_type' => $type ? [
                'id' => $type->id,
                'key' => $type->key,
                'label' => $type->label,
                'module_key' => $type->module_key,
                'scopes' => $type->scopes,
                'series' => $type->seriesDefinitions(),
                'required' => (bool) $type->required,
                'default_format' => $type->default_format,
                'default_padding' => (int) $type->default_padding,
                'reset_period' => $type->reset_period,
            ] : null,
            'branch_id' => $this->branch_id,
            'branch_name' => $branch?->name,
            'branch_code' => $branch?->code,
            'terminal_id' => $this->terminal_id,
            'terminal_code' => $terminal?->terminal_code,
            'terminal_name' => $terminal?->name,
            'fiscal_year_id' => $this->fiscal_year_id,
            'fiscal_year_name' => $fiscalYear?->name,
            'series' => $this->series,
            'prefix' => $this->prefix,
            'suffix' => $this->suffix,
            'sequence_format' => $this->sequence_format,
            'next_number' => (int) $this->next_number,
            'padding' => (int) $this->padding,
            'reset_period' => $this->reset_period,
            'last_generated_no' => $this->last_generated_no,
            'issued_count' => (int) ($this->events_count ?? 0),
            'is_locked' => (bool) $this->is_locked,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
