<?php

namespace App\Models\Tenant\Promotion;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Promotion\PromotionRuleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PromotionRule extends Model
{
    /** @use HasFactory<PromotionRuleFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'promotion_id',
        'condition_type',
        'condition_quantity',
        'condition_value',
        'condition_items',
        'action_type',
        'action_quantity',
        'action_percentage',
        'action_amount',
        'benefit_applies_to',
        'benefit_item_id',
        'max_applications_per_order',
    ];
}
