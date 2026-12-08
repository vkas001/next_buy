<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Integrations\Enums\BiometricModality;
use Illuminate\Database\Eloquent\Model;

/**
 * An encrypted biometric template for an employee (subject = employee in v1).
 */
class IntegrationBiometric extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'employee_id',
        'modality',
        'finger_index',
        'template_format',
        'template_encrypted',
        'quality',
        'definition_key',
        'status',
        'consented_at',
        'enrolled_at',
        'revoked_at',
    ];

    protected $hidden = [
        'template_encrypted',
    ];

    protected $casts = [
        'modality' => BiometricModality::class,
        'template_encrypted' => 'encrypted',
        'finger_index' => 'integer',
        'quality' => 'integer',
        'consented_at' => 'datetime',
        'enrolled_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];
}
