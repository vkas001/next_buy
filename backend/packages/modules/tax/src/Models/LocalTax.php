<?php

namespace Ibiz\Modules\Tax\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LocalTax extends Model
{
    use CompanyScoped, HasFactory;

    protected $table = 'local_taxes';

    protected $fillable = [
        'branch_id',
        'local_city',
        'default_type',
        'rate_import_export',
        'rate_import_export_schg',
        'entry_tax',
        'service_tax',
        'is_active',
    ];

    protected $casts = [
        'rate_import_export' => 'decimal:2',
        'rate_import_export_schg' => 'decimal:2',
        'entry_tax' => 'decimal:2',
        'service_tax' => 'decimal:2',
        'is_active' => 'boolean',
    ];
}
