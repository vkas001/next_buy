<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A fee receipt (payment) against an invoice. Money is integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_fee_receipts')) {
            return;
        }

        Schema::create('school_fee_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('school_fee_invoices')->cascadeOnDelete();
            $table->string('receipt_no', 60)->unique();
            $table->date('paid_on');
            $table->bigInteger('amount_minor');
            $table->string('method', 40)->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['invoice_id'], 'school_fee_receipts_invoice_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_fee_receipts');
    }
};
