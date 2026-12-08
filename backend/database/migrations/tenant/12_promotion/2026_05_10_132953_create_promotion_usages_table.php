<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('promotion_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignIdFor(CompanyAccount::class)->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('company_customer_id')->nullable();
            $table->unsignedBigInteger('sale_invoice_id')->nullable()->index();

            $table->string('coupon_code')->nullable()->index();  // If promotion uses a coupon code
            $table->bigInteger('discount_amount');
            $table->json('applied_rules');  // Snapshot of rules applied

            $table->timestamps();

            $table->index(['promotion_id', 'company_customer_id']);
            $table->index(['coupon_code', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('promotion_usages');
    }
};

