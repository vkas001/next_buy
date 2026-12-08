<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->string('scope');              // company | tenant

            // Company realm (nullable for tenant-scoped intents; no FK on
            // branches/fiscal_years — those tables only exist in company DBs)
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->unsignedBigInteger('fiscal_year_id')->nullable()->index();

            // Tenant realm (nullable for company-scoped intents)
            $table->string('tenant_id')->nullable()->index();

            // Payable target
            $table->nullableMorphs('payable');              // SalesDocument (company), AppModule (tenant)
            $table->string('payable_purpose')->nullable();

            // Gateway
            $table->string('gateway');                     // gateway key (khalti, esewa, etc.)
            $table->string('gateway_definition_key');
            $table->string('gateway_intent_id')->nullable();   // pidx / booking_id
            $table->string('gateway_reference')->nullable()->index(); // TXNID / transaction_uuid / purchase_order_id
            $table->string('gateway_transaction_id')->nullable();

            // Amounts
            $table->unsignedBigInteger('amount');           // paisa
            $table->unsignedBigInteger('captured_amount')->nullable();
            $table->unsignedBigInteger('refunded_amount')->default(0);
            $table->string('currency', 3)->default('NPR');

            // State
            $table->string('status')->default('initiated'); // initiated→authorized→captured|voided|failed|cancelled→settled|refunded
            $table->string('failure_reason')->nullable();
            $table->string('idempotency_key')->unique();

            // Callback
            $table->json('callback_response')->nullable();
            $table->timestamp('verified_at')->nullable();

            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['scope', 'company_id', 'status']);
            $table->index(['scope', 'tenant_id', 'status']);
            $table->index(['gateway_definition_key', 'gateway_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_intents');
    }
};
