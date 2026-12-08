<?php

namespace App\Models\Tenant\Ird;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class IrdBill extends Model
{
    use CompanyScoped;

    protected $table = 'ird_bills';

    protected $fillable = [
        'id',
        'branch_id',
        'fiscal_year',
        'fiscal_year_id',
        'bill_date_np',
        'bill_no',
        'customer_name',
        'customer_pan',
        'bill_date',
        'amount',
        'discount',
        'taxable_amount',
        'tax_amount',
        'total_amount',
        'is_sync_with_ird',
        'is_bill_printed',
        'is_bill_active',
        'printed_time',
        'entered_by',
        'printed_by',
        'is_realtime',
        'payment_method',
        'vat_refund_amount',
        'transaction_id',
    ];

    protected $casts = [
        'bill_date' => 'date',
        'printed_time' => 'datetime',
        'amount' => 'integer',
        'discount' => 'integer',
        'taxable_amount' => 'integer',
        'tax_amount' => 'integer',
        'total_amount' => 'integer',
        'vat_refund_amount' => 'integer',
        'is_sync_with_ird' => 'boolean',
        'is_bill_printed' => 'boolean',
        'is_bill_active' => 'boolean',
        'is_realtime' => 'boolean',
    ];

    public function scopeInvoiceFilter($query, array $filters)
    {
        return $query
            ->when($filters['fiscal_year'] ?? null, fn ($q, $v) => $q->where('fiscal_year', $v))
            ->when($filters['bill_no'] ?? null, fn ($q, $v) => $q->where('bill_no', 'like', "%{$v}%"))
            ->when($filters['customer_name'] ?? null, fn ($q, $v) => $q->where('customer_name', 'like', "%{$v}%"))
            ->when($filters['customer_pan'] ?? null, fn ($q, $v) => $q->where('customer_pan', $v))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('bill_date', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('bill_date', '<=', $v))
            ->when(isset($filters['is_sync_with_ird']), fn ($q) => $q->where('is_sync_with_ird', $filters['is_sync_with_ird'])
            )
            ->when(isset($filters['is_printed']), fn ($q) => $q->where('is_bill_printed', $filters['is_printed'])
            )
            ->when(isset($filters['is_active']), fn ($q) => $q->where('is_bill_active', $filters['is_active'])
            );
    }
}
