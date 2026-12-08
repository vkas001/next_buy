<?php

namespace App\Models\Tenant\Promotion;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Promotion\PromotionCustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PromotionCustomer extends Model
{
    /** @use HasFactory<PromotionCustomerFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'promotion_id',
        'account_id',
    ];
}
