<?php

namespace Ibiz\Modules\Billing\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiscountStructure extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'name',
        'type',
        'discount_on',
        'caption',
        'alias',
        'discount_as',
        'application_type',
        'value',
        'is_active',
        'description',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function rules(): HasMany
    {
        return $this->hasMany(DiscountRule::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
