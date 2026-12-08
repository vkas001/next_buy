<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * A hospital visit type (consultation, follow-up, procedure, …). `fee_minor`
 * is the default fee in integer minor units, stored only.
 */
class HospVisitType extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'name',
        'slug',
        'fee_minor',
        'is_active',
    ];

    protected $casts = [
        'fee_minor' => 'integer',
        'is_active' => 'boolean',
    ];
}
