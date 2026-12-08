<?php

namespace App\Models\Tenant\Promotion;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Promotion\PromotionBranchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PromotionBranch extends Model
{
    /** @use HasFactory<PromotionBranchFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'promotion_id',
    ];
}
