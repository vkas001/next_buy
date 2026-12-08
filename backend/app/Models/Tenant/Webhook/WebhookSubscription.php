<?php

namespace App\Models\Tenant\Webhook;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WebhookSubscription extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $fillable = [
        'url',
        'secret',
        'events',
        'is_active',
    ];

    protected $casts = [
        'events' => 'array',
        'is_active' => 'boolean',
    ];

    public function shouldFire(string $event): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if (empty($this->events)) {
            return true;
        }

        return in_array($event, $this->events);
    }
}
