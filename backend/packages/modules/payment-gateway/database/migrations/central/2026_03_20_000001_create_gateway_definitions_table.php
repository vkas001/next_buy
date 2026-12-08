<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('display_name');
            $table->string('protocol');                  // manual | hmac_form_post | api_redirect | rsa_form_post
            $table->text('description')->nullable();

            // Endpoints
            $table->string('checkout_url_template')->nullable();
            $table->string('verify_url_template')->nullable();
            $table->string('refund_url_template')->nullable();
            $table->string('cancel_url_template')->nullable();
            $table->string('status_check_url_template')->nullable();
            $table->string('detail_url_template')->nullable();

            // Auth
            $table->string('auth_type')->default('none'); // header_key | basic_auth | hmac | rsa | none
            $table->string('auth_header_template')->nullable();

            // Checkout
            $table->string('checkout_method')->default('api_redirect'); // form_post | api_redirect | none
            $table->string('amount_format')->default('paisa');          // paisa | decimal_rupees
            $table->unsignedInteger('amount_divisor')->default(1);      // 100 for decimal_rupees

            // Callback
            $table->string('callback_type')->default('redirect_query'); // redirect_query | base64_body | server_post | pull_only
            $table->string('signature_algorithm')->default('none');     // hmac_sha256 | rsa_sha256withrsa | none
            $table->string('signature_input_format')->default('comma_separated'); // comma_separated | sorted_concat | json

            // Mobile
            $table->string('mobile_protocol')->default('none'); // none | sdk | intent_deeplink
            $table->string('mobile_sdk_type')->nullable();

            // Refund / cancel
            $table->string('refund_type')->default('portal'); // api | portal | none
            $table->string('cancel_type')->default('none');   // api | auto_expire | none
            $table->string('refund_amount_format')->nullable();

            // Field mappings
            $table->json('checkout_fields')->nullable();
            $table->json('callback_fields')->nullable();
            $table->json('verify_fields')->nullable();
            $table->json('status_mapping')->nullable();
            $table->json('error_mapping')->nullable();
            $table->json('extra_config')->nullable();

            // State
            $table->string('group')->default('nepal'); // nepal | international | other
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_definitions');
    }
};
