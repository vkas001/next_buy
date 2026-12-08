<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NtfDelivery extends Model
{
    use CompanyScoped;

    public const STATUS_PENDING = 'pending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'notification_id',
        'channel',
        'provider',
        'status',
        'error',
        'sent_at',
    ];

    protected $casts = [
        'notification_id' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function notification(): BelongsTo
    {
        return $this->belongsTo(NtfNotification::class, 'notification_id');
    }
}
