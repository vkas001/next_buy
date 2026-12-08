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

            // Company realm: company_id is a plain column (no FK — the
            // companies table only exists in the tenant DB, not the company
            // DB; branches/fiscal_years/users exist in the company DB).
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('fiscal_year_id')->nullable()->constrained('fiscal_years')->nullOnDelete();

            // Tenant realm (nullable for company-scoped intents)
            $table->string('tenant_id')->nullable()->index();

            // Payable target
            $table->nullableMorphs('payable');
            $table->string('payable_purpose')->nullable();

            // Gateway
            $table->string('gateway');
            $table->string('gateway_definition_key');
            $table->string('gateway_intent_id')->nullable();
            $table->string('gateway_reference')->nullable()->index();
            $table->string('gateway_transaction_id')->nullable();

            // Amounts
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('captured_amount')->nullable();
            $table->unsignedBigInteger('refunded_amount')->default(0);
            $table->string('currency', 3)->default('NPR');

            // State
            $table->string('status')->default('initiated');
            $table->string('failure_reason')->nullable();
            $table->string('idempotency_key')->unique();

            // Callback
            $table->json('callback_response')->nullable();
            $table->timestamp('verified_at')->nullable();

            // created_by_user_id is a cross-tier reference (the auth user may
            // be a tenant-DB management user or a company-DB employee), so no
            // FK is declared — the company DB's users table only holds
            // company employees.
            $table->unsignedBigInteger('created_by_user_id')->nullable()->index();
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
