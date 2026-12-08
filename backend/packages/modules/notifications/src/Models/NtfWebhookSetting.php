<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class NtfWebhookSetting extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'url',
        'secret',
        'is_active',
    ];

    protected $casts = [
        'secret' => 'encrypted',
        'is_active' => 'boolean',
    ];
}
