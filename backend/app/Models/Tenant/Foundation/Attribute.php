<?php

namespace App\Models\Tenant\Foundation;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Foundation\AttributeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Attribute extends Model
{
    /** @use HasFactory<AttributeFactory> */
    use CompanyScoped, HasFactory;

    public $fillable = [
        'attributable_type',
        'attributable_id',
        'key',
        'value',
    ];

    public function attributable()
    {
        return $this->morphTo();
    }
}
