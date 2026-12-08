<?php

namespace Ibiz\Modules\Masters\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Masters\Database\Factories\LookupValueFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(LookupValueFactory::class)]
class LookupValue extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'group_key',
        'label',
        'label_alias',
        'value',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForGroup($query, string $groupKey)
    {
        return $query->where('group_key', $groupKey);
    }
}
