<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Ibiz\Modules\Website\Models\WebsiteContactSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Authenticated management inbox shape for a contact submission.
 *
 * Abuse metadata (`ip_hash`, `user_agent_hash`) is deliberately not exposed.
 *
 * @mixin WebsiteContactSubmission
 */
class WebsiteContactSubmissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'form_key' => $this->form_key,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'subject' => $this->subject,
            'message' => $this->message,
            'consent_at' => $this->consent_at?->toISOString(),
            'source_url' => $this->source_url,
            'status' => $this->status?->value,
            'internal_notes' => $this->internal_notes,
            'submitted_at' => $this->submitted_at?->toISOString(),
            'read_at' => $this->read_at?->toISOString(),
            'replied_at' => $this->replied_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
