<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class NtfSetting extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'notifiable_type',
        'notifiable_id',
        'category',
        'channel',
        'enabled',
    ];

    protected $casts = [
        'notifiable_id' => 'integer',
        'enabled' => 'boolean',
    ];
}
