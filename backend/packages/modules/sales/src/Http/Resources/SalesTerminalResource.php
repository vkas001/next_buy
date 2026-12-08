<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesTerminalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'terminal_code' => $this->terminal_code,
            'terminal_type_id' => $this->terminal_type_id === null ? null : (int) $this->terminal_type_id,
            'terminal_type' => $this->whenLoaded('terminalType', fn () => [
                'id' => $this->terminalType->id,
                'name' => $this->terminalType->name,
                'code' => $this->terminalType->code,
            ]),
            'branch_id' => $this->branch_id === null ? null : (int) $this->branch_id,
            'serial_number' => $this->serial_number,
            'mac_address' => $this->mac_address,
            'ip_address' => $this->ip_address,
            'status' => $this->status,
            'is_active' => (bool) $this->is_active,
            'last_heartbeat_at' => $this->last_heartbeat_at?->toISOString(),
            'default_company_account_id' => $this->default_company_account_id === null ? null : (int) $this->default_company_account_id,
            'document_template_id' => $this->document_template_id === null ? null : (int) $this->document_template_id,
        ];
    }
}
