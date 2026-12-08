<?php

namespace App\Models\Tenant\Promotion;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Promotion\PromotionItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PromotionItem extends Model
{
    /** @use HasFactory<PromotionItemFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'promotion_id',
        'item_id',
        'item_unit_id',
        'category_id',
        'item_group_id',
        'applicability_type',
    ];
}
