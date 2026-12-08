<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the gateway_definitions table with the three supported gateways:
 * Khalti (api_redirect), eSewa (hmac_form_post), ConnectIPS (rsa_form_post).
 *
 * Idempotent — safe to run on every install.
 */
return new class extends Migration
{
    public function up(): void
    {
        $gateways = [
            [
                'key' => 'khalti',
                'display_name' => 'Khalti',
                'protocol' => 'api_redirect',
                'description' => 'Khalti Payment Gateway (KPG) — Nepal\'s leading digital wallet. Supports Khalti wallet, eBanking, mobile banking, SCT/VISA cards, and connectIPS.',
                'checkout_url_template' => '{base_url}/api/v2/epayment/initiate/',
                'verify_url_template' => '{base_url}/api/v2/epayment/lookup/',
                'refund_url_template' => '{base_url}/api/merchant-transaction/{transaction_id}/refund/',
                'auth_type' => 'header_key',
                'auth_header_template' => 'Key {secret_key}',
                'checkout_method' => 'api_redirect',
                'amount_format' => 'paisa',
                'amount_divisor' => 1,
                'callback_type' => 'redirect_query',
                'signature_algorithm' => 'hmac_sha256',
                'signature_input_format' => 'sorted_concat',
                'mobile_protocol' => 'sdk',
                'mobile_sdk_type' => 'android,flutter,ios',
                'refund_type' => 'api',
                'cancel_type' => 'auto_expire',
                'refund_amount_format' => 'paisa',
                'checkout_fields' => json_encode([
                    ['our_field' => 'amount', 'gateway_field' => 'amount', 'required' => true, 'signed' => false],
                    ['our_field' => 'idempotency_key', 'gateway_field' => 'purchase_order_id', 'required' => true, 'signed' => false],
                    ['our_field' => 'description', 'gateway_field' => 'purchase_order_name', 'required' => true, 'signed' => false],
                    ['our_field' => 'return_url', 'gateway_field' => 'return_url', 'required' => true, 'signed' => false],
                    ['our_field' => 'website_url', 'gateway_field' => 'website_url', 'required' => true, 'signed' => false],
                    ['our_field' => 'customer_name', 'gateway_field' => 'customer_info.name', 'required' => false, 'signed' => false],
                    ['our_field' => 'customer_email', 'gateway_field' => 'customer_info.email', 'required' => false, 'signed' => false],
                    ['our_field' => 'customer_phone', 'gateway_field' => 'customer_info.phone', 'required' => false, 'signed' => false],
                ]),
                'callback_fields' => json_encode([
                    ['gateway_field' => 'pidx', 'our_field' => 'gateway_intent_id', 'signed' => true],
                    ['gateway_field' => 'amount', 'our_field' => 'amount', 'signed' => true],
                    ['gateway_field' => 'purchase_order_id', 'our_field' => 'gateway_reference', 'signed' => true],
                    ['gateway_field' => 'transaction_id', 'our_field' => 'gateway_transaction_id', 'signed' => true],
                    ['gateway_field' => 'status', 'our_field' => 'status', 'signed' => true],
                    ['gateway_field' => 'mobile', 'our_field' => 'customer_phone', 'signed' => true],
                ]),
                'verify_fields' => json_encode([
                    ['our_field' => 'pidx', 'gateway_field' => 'pidx', 'signed' => false],
                ]),
                'status_mapping' => json_encode([
                    'Completed' => 'completed',
                    'Pending' => 'pending',
                    'Initiated' => 'initiated',
                    'Refunded' => 'refunded',
                    'Partially Refunded' => 'partially_refunded',
                    'Expired' => 'expired',
                    'Canceled' => 'cancelled',
                ]),
                'error_mapping' => json_encode([
                    'validation_error' => 'payment:validation_error',
                    'authentication_error' => 'payment:authentication_error',
                ]),
                'group' => 'nepal',
                'sort_order' => 10,
                'is_active' => true,
            ],
            [
                'key' => 'esewa',
                'display_name' => 'eSewa',
                'protocol' => 'hmac_form_post',
                'description' => 'eSewa ePay — Nepal\'s most popular mobile wallet. Supports eSewa wallet, eBanking, and mobile banking.',
                'checkout_url_template' => '{base_url}/api/epay/main/v2/form',
                'verify_url_template' => '{base_url}/api/epay/transaction/status/',
                'auth_type' => 'hmac',
                'auth_header_template' => null,
                'checkout_method' => 'form_post',
                'amount_format' => 'decimal_rupees',
                'amount_divisor' => 100,
                'callback_type' => 'base64_body',
                'signature_algorithm' => 'hmac_sha256',
                'signature_input_format' => 'comma_separated',
                'mobile_protocol' => 'intent_deeplink',
                'refund_type' => 'portal',
                'cancel_type' => 'none',
                'checkout_fields' => json_encode([
                    ['our_field' => 'amount', 'gateway_field' => 'amount', 'required' => true, 'signed' => false],
                    ['our_field' => 'tax_amount', 'gateway_field' => 'tax_amount', 'required' => true, 'default' => '0', 'signed' => false],
                    ['our_field' => 'total_amount', 'gateway_field' => 'total_amount', 'required' => true, 'signed' => true],
                    ['our_field' => 'idempotency_key', 'gateway_field' => 'transaction_uuid', 'required' => true, 'signed' => true],
                    ['our_field' => 'product_code', 'gateway_field' => 'product_code', 'required' => true, 'signed' => true],
                    ['our_field' => 'product_service_charge', 'gateway_field' => 'product_service_charge', 'required' => true, 'default' => '0', 'signed' => false],
                    ['our_field' => 'product_delivery_charge', 'gateway_field' => 'product_delivery_charge', 'required' => true, 'default' => '0', 'signed' => false],
                    ['our_field' => 'success_url', 'gateway_field' => 'success_url', 'required' => true, 'signed' => false],
                    ['our_field' => 'failure_url', 'gateway_field' => 'failure_url', 'required' => true, 'signed' => false],
                    ['our_field' => 'signed_field_names', 'gateway_field' => 'signed_field_names', 'required' => true, 'default' => 'total_amount,transaction_uuid,product_code', 'signed' => false],
                ]),
                'callback_fields' => json_encode([
                    ['gateway_field' => 'transaction_code', 'our_field' => 'gateway_transaction_id', 'signed' => true],
                    ['gateway_field' => 'status', 'our_field' => 'status', 'signed' => true],
                    ['gateway_field' => 'total_amount', 'our_field' => 'amount', 'signed' => true],
                    ['gateway_field' => 'transaction_uuid', 'our_field' => 'gateway_reference', 'signed' => true],
                    ['gateway_field' => 'product_code', 'our_field' => 'product_code', 'signed' => true],
                ]),
                'verify_fields' => json_encode([
                    ['our_field' => 'product_code', 'gateway_field' => 'product_code', 'signed' => false],
                    ['our_field' => 'amount', 'gateway_field' => 'total_amount', 'signed' => false],
                    ['our_field' => 'idempotency_key', 'gateway_field' => 'transaction_uuid', 'signed' => false],
                ]),
                'status_mapping' => json_encode([
                    'COMPLETE' => 'completed',
                    'PENDING' => 'pending',
                    'FULL_REFUND' => 'refunded',
                    'PARTIAL_REFUND' => 'partially_refunded',
                    'AMBIGUOUS' => 'pending',
                    'NOT_FOUND' => 'failed',
                    'CANCELED' => 'cancelled',
                ]),
                'error_mapping' => json_encode([
                    'validation_error' => 'payment:validation_error',
                ]),
                'group' => 'nepal',
                'sort_order' => 20,
                'is_active' => true,
            ],
            [
                'key' => 'connectips',
                'display_name' => 'ConnectIPS',
                'protocol' => 'rsa_form_post',
                'description' => 'ConnectIPS (NCHL) — hosted-checkout payment gateway. Customers pay via their bank\'s internet banking portal.',
                'checkout_url_template' => '{base_url}/connectipswebgw/loginpage',
                'verify_url_template' => '{base_url}/connectipswebws/api/creditor/validatetxn',
                'detail_url_template' => '{base_url}/connectipswebws/api/creditor/gettxndetail',
                'auth_type' => 'rsa',
                'auth_header_template' => null,
                'checkout_method' => 'form_post',
                'amount_format' => 'paisa',
                'amount_divisor' => 1,
                'callback_type' => 'pull_only',
                'signature_algorithm' => 'rsa_sha256withrsa',
                'signature_input_format' => 'comma_separated',
                'mobile_protocol' => 'none',
                'refund_type' => 'portal',
                'cancel_type' => 'none',
                'checkout_fields' => json_encode([
                    ['our_field' => 'merchant_id', 'gateway_field' => 'MERCHANTID', 'required' => true, 'signed' => true, 'from_credential' => 'merchant_id'],
                    ['our_field' => 'app_id', 'gateway_field' => 'APPID', 'required' => true, 'signed' => true, 'from_credential' => 'app_id'],
                    ['our_field' => 'app_name', 'gateway_field' => 'APPNAME', 'required' => true, 'signed' => true, 'from_credential' => 'app_name'],
                    ['our_field' => 'idempotency_key', 'gateway_field' => 'TXNID', 'required' => true, 'signed' => true, 'max_length' => 20],
                    ['our_field' => 'date', 'gateway_field' => 'TXNDATE', 'required' => true, 'signed' => true, 'format' => 'd-m-Y'],
                    ['our_field' => 'currency', 'gateway_field' => 'TXNCRNCY', 'required' => true, 'signed' => true, 'default' => 'NPR'],
                    ['our_field' => 'amount', 'gateway_field' => 'TXNAMT', 'required' => true, 'signed' => true],
                    ['our_field' => 'idempotency_key', 'gateway_field' => 'REFERENCEID', 'required' => true, 'signed' => true],
                    ['our_field' => 'description', 'gateway_field' => 'REMARKS', 'required' => true, 'signed' => true, 'max_length' => 50],
                    ['our_field' => 'description', 'gateway_field' => 'PARTICULARS', 'required' => true, 'signed' => true, 'max_length' => 100],
                ]),
                'verify_fields' => json_encode([
                    ['our_field' => 'merchant_id', 'gateway_field' => 'merchantId', 'signed' => true, 'from_credential' => 'merchant_id'],
                    ['our_field' => 'app_id', 'gateway_field' => 'appId', 'signed' => true, 'from_credential' => 'app_id'],
                    ['our_field' => 'gateway_reference', 'gateway_field' => 'referenceId', 'signed' => true],
                    ['our_field' => 'amount', 'gateway_field' => 'txnAmt', 'signed' => true],
                ]),
                'status_mapping' => json_encode([
                    'SUCCESS' => 'completed',
                    'FAILED' => 'failed',
                    'ERROR' => 'error',
                ]),
                'error_mapping' => json_encode([
                    'validation_error' => 'payment:validation_error',
                ]),
                'extra_config' => json_encode([
                    'credit_status_success' => ['000', '999', 'DEFER'],
                    'txnid_max_length' => 20,
                    'date_format' => 'd-m-Y',
                    'verify_auth_type' => 'basic_auth',
                    'signature_constant_fields' => 'TOKEN=TOKEN',
                ]),
                'group' => 'nepal',
                'sort_order' => 30,
                'is_active' => true,
            ],
            [
                'key' => 'manual',
                'display_name' => 'Manual / Offline',
                'protocol' => 'manual',
                'description' => 'Manual / offline payment recorded directly by the user — no gateway interaction. Used for cash, bank transfer, and cheque settlements.',
                'checkout_url_template' => null,
                'verify_url_template' => null,
                'auth_type' => 'none',
                'auth_header_template' => null,
                'checkout_method' => 'none',
                'amount_format' => 'paisa',
                'amount_divisor' => 1,
                'callback_type' => 'none',
                'signature_algorithm' => 'none',
                'signature_input_format' => 'none',
                'mobile_protocol' => 'none',
                'refund_type' => 'portal',
                'cancel_type' => 'none',
                'checkout_fields' => json_encode([]),
                'callback_fields' => json_encode([]),
                'verify_fields' => json_encode([]),
                'status_mapping' => json_encode([
                    'completed' => 'completed',
                ]),
                'error_mapping' => json_encode([]),
                'group' => 'internal',
                'sort_order' => 999,
                'is_active' => true,
            ],
        ];

        foreach ($gateways as $data) {
            DB::table('gateway_definitions')->updateOrInsert(
                ['key' => $data['key']],
                $data,
            );
        }
    }

    public function down(): void
    {
        DB::table('gateway_definitions')->whereIn('key', ['khalti', 'esewa', 'connectips', 'manual'])->delete();
    }
};
