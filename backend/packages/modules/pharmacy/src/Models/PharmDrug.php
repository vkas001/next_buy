<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A drug in the catalog. `tax_category_id` is a soft reference to the tax
 * module — pharmacy declares no cross-module foreign keys.
 */
class PharmDrug extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'generic_name',
        'form',
        'strength',
        'is_controlled',
        'tax_category_id',
        'is_active',
    ];

    protected $casts = [
        'is_controlled' => 'boolean',
        'tax_category_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function batches(): HasMany
    {
        return $this->hasMany(PharmBatch::class, 'drug_id');
    }
}
