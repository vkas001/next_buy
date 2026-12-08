<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Models;

use App\Models\AppModule;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppModulePurchase extends Model
{
    protected $fillable = [
        'tenant_id',
        'app_module_id',
        'app_module_plan_id',
        'payment_intent_id',
        'gateway_definition_key',
        'gateway_reference',
        'price',
        'billing_cycle',
        'status',
        'purchased_at',
        'expires_at',
    ];

    protected $casts = [
        'price' => 'integer',
        'purchased_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(AppModule::class, 'app_module_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AppModulePlan::class, 'app_module_plan_id');
    }
}
