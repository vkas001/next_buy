<?php

declare(strict_types=1);

namespace Ibiz\Modules\Resources\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A configurable unit type — room, bed, table, ward, station, or any custom
 * type a vertical registers. `code` is the stable machine key.
 */
class ResourceType extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function resources(): HasMany
    {
        return $this->hasMany(Resource::class, 'resource_type_id');
    }
}
