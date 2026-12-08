<?php

namespace App\Models\Tenant\Promotion;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Promotion\PromotionTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PromotionType extends Model
{
    /** @use HasFactory<PromotionTypeFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'code',
        'name',
        'description',
        'calculation_class',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
