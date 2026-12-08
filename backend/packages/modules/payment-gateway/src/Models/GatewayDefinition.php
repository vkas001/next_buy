<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Models;

use Illuminate\Database\Eloquent\Model;

class GatewayDefinition extends Model
{
    protected $fillable = [
        'key',
        'display_name',
        'protocol',
        'description',
        'checkout_url_template',
        'verify_url_template',
        'refund_url_template',
        'cancel_url_template',
        'status_check_url_template',
        'detail_url_template',
        'auth_type',
        'auth_header_template',
        'checkout_method',
        'amount_format',
        'amount_divisor',
        'callback_type',
        'signature_algorithm',
        'signature_input_format',
        'mobile_protocol',
        'mobile_sdk_type',
        'refund_type',
        'cancel_type',
        'refund_amount_format',
        'checkout_fields',
        'callback_fields',
        'verify_fields',
        'status_mapping',
        'error_mapping',
        'extra_config',
        'group',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'checkout_fields' => 'array',
        'callback_fields' => 'array',
        'verify_fields' => 'array',
        'status_mapping' => 'array',
        'error_mapping' => 'array',
        'extra_config' => 'array',
        'is_active' => 'boolean',
        'amount_divisor' => 'integer',
        'sort_order' => 'integer',
    ];

    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }
}
