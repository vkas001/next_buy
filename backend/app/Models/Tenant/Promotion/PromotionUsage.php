<?php

namespace App\Models\Tenant\Promotion;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Promotion\PromotionUsageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PromotionUsage extends Model
{
    /** @use HasFactory<PromotionUsageFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'promotion_id',
        'company_account_id',
        'company_customer_id',
        'sale_invoice_id',
        'coupon_code',
        'discount_amount',
        'applied_rules',
    ];
}
