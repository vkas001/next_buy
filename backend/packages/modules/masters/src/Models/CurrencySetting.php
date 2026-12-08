<?php

namespace Ibiz\Modules\Masters\Models;

use App\Models\Company;
use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurrencySetting extends Model
{
    use CompanyScoped;
    use HasFactory;

    protected $fillable = [
        'currency_name',
        'symbol',
        'string',
        'sub_string',
        'format',
        'character',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
