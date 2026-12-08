<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * A booking type (consultation / reservation / session / slot).
 */
class ApptVisitType extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'name',
        'slug',
        'duration_minutes',
        'color',
        'is_active',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
        'is_active' => 'boolean',
    ];
}
