<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class HospLabTest extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'name',
        'code',
        'category',
        'specimen',
        'unit',
        'reference_range',
        'price_minor',
        'is_active',
    ];

    protected $casts = [
        'price_minor' => 'integer',
        'is_active' => 'boolean',
    ];
}
