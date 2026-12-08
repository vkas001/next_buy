<?php

declare(strict_types=1);

namespace Ibiz\Modules\Commissions\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * A commission entry projected from a posted sales document. Read-only: the
 * projection is idempotent per `sales_document_id` and never mutated after
 * creation. All money columns are integer minor units.
 */
class CommissionEntry extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'sales_document_id',
        'employee_id',
        'commission_rule_id',
        'commission_type',
        'rate_bps',
        'flat_minor',
        'base_amount_minor',
        'commission_minor',
        'document_date',
    ];

    protected $casts = [
        'sales_document_id' => 'integer',
        'employee_id' => 'integer',
        'commission_rule_id' => 'integer',
        'rate_bps' => 'integer',
        'flat_minor' => 'integer',
        'base_amount_minor' => 'integer',
        'commission_minor' => 'integer',
        'document_date' => 'date',
    ];
}
