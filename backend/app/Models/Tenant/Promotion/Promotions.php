<?php

namespace App\Models\Tenant\Promotion;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Promotion\PromotionsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Promotions extends Model
{
    /** @use HasFactory<PromotionsFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'promotion_type_id',
        'name',
        'code',
        'description',
        'starts_at',
        'ends_at',
        'timezone',
        'recurrence',
        'days_of_week',
        'apply_to_all_items',
        'apply_to_all_customers',
        'apply_to_all_branches',
        'stackable',
        'stack_priority',
        'usage_limit_per_customer',
        'usage_limit_total',
        'min_cart_quantity',
        'min_cart_value',
        'status',
        'created_by_user_id',
    ];

    protected $casts = [
        'apply_to_all_items' => 'boolean',
        'apply_to_all_customers' => 'boolean',
        'apply_to_all_branches' => 'boolean',
        'stackable' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];
}
