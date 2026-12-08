<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Website\Enums\ContactSubmissionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Public contact submission / management inbox row (plan §4.8).
 *
 * Company-tier (CompanyScoped): the inbox is written and read only inside the
 * company database the public host resolved to. We store hashes for abuse
 * correlation, never the raw IP or user agent. No soft deletes — the inbox is
 * a durable record.
 */
class WebsiteContactSubmission extends Model
{
    use CompanyScoped;

    protected $table = 'website_contact_submissions';

    protected $fillable = [
        'form_key',
        'name',
        'email',
        'phone',
        'subject',
        'message',
        'consent_at',
        'source_url',
        'status',
        'internal_notes',
        'ip_hash',
        'user_agent_hash',
        'submitted_at',
        'read_at',
        'replied_at',
    ];

    protected $casts = [
        'status' => ContactSubmissionStatus::class,
        'consent_at' => 'datetime',
        'submitted_at' => 'datetime',
        'read_at' => 'datetime',
        'replied_at' => 'datetime',
    ];

    /**
     * @param  Builder<WebsiteContactSubmission>  $query
     * @return Builder<WebsiteContactSubmission>
     */
    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }
}
