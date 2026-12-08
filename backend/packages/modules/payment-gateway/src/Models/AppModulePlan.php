<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Models;

use App\Models\AppModule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppModulePlan extends Model
{
    protected $fillable = [
        'app_module_id',
        'name',
        'billing_cycle',
        'price',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(AppModule::class, 'app_module_id');
    }
}
