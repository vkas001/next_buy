<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An in-app notification row. `data` is a sanitized payload (never secrets).
 */
class NtfNotification extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'type',
        'category',
        'priority',
        'notifiable_type',
        'notifiable_id',
        'branch_id',
        'title',
        'body',
        'data',
        'dedupe_key',
        'read_at',
    ];

    protected $casts = [
        'notifiable_id' => 'integer',
        'branch_id' => 'integer',
        'data' => 'array',
        'read_at' => 'datetime',
    ];

    public function deliveries(): HasMany
    {
        return $this->hasMany(NtfDelivery::class, 'notification_id');
    }

    /**
     * @param  Builder<NtfNotification>  $query
     */
    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    /**
     * @param  Builder<NtfNotification>  $query
     */
    public function scopeForNotifiable(Builder $query, string $type, int|string $id): Builder
    {
        return $query->where('notifiable_type', $type)->where('notifiable_id', $id);
    }
}
