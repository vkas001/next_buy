<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HospWard extends Model
{
    use CompanyScoped;

    protected $fillable = ['name', 'code', 'floor', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function beds(): HasMany
    {
        return $this->hasMany(HospBed::class, 'ward_id');
    }
}
