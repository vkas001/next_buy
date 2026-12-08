<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

class SchoolFeeHead extends Model
{
    use CompanyScoped;

    protected $fillable = ['name', 'code', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
