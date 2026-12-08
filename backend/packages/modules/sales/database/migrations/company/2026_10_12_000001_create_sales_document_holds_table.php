<?php

use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Held / suspended / layaway carts (retail plan P1).
 *
 * A hold parks a cart as a JSON snapshot (`payload`) plus an optional customer
 * deposit (`deposit_minor`, integer minor units). A deposit posts DR cash /
 * CR `ADVANCE_FROM_CUSTOMERS` through the shared posting kernel; converting a
 * hold materialises a draft sales document from the snapshot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_document_holds', function (Blueprint $table) {
            $table->id();

            // Context (company-tier data is isolated by database; company_id
            // mirrors the terminal/session tables so the row is self-describing).
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->unsignedBigInteger('fiscal_year_id')->nullable()->index();
            $table->unsignedBigInteger('company_customer_id')->nullable()->index();

            // Identity
            $table->string('hold_number', 50)->unique();
            $table->string('status', 20)->default('held')->index();
            $table->foreignIdFor(SalesDocumentType::class)->nullable()->constrained()->nullOnDelete();

            // Layaway
            $table->bigInteger('deposit_minor')->default(0);
            $table->date('pickup_on')->nullable()->index();

            // The parked cart (header attributes + line inputs) used to resume
            // or convert the hold without re-entering the sale.
            $table->json('payload')->nullable();

            // Set when the hold is converted into a sales document.
            $table->unsignedBigInteger('sales_document_id')->nullable()->index();

            // Audit
            $table->unsignedBigInteger('created_by_user_id');
            $table->text('notes')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_document_holds');
    }
};
