<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TerminalPrintJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'terminal_id' => $this->terminal_id,
            'job_type' => $this->job_type,
            'status' => $this->status,
            'priority' => (int) $this->priority,
            'pages' => $this->pages,
            'attempts' => (int) $this->attempts,
            'error_message' => $this->error_message,
            'content' => $this->content,
            'queued_at' => $this->queued_at?->toISOString(),
            'printed_at' => $this->printed_at?->toISOString(),
            'failed_at' => $this->failed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
