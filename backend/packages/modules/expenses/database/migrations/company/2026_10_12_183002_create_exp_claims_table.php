<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An employee expense reimbursement claim. `employee_id` and `approved_by` are
 * SOFT references (no cross-module FK). `amount_minor` is the server-computed sum
 * of the claim lines in integer minor units (skill R58); it is never trusted from
 * the client. The status machine is draft|submitted|approved|rejected|paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('exp_claims')) {
            return;
        }

        Schema::create('exp_claims', function (Blueprint $table): void {
            $table->id();

            // Soft references (no FK): HRM employee, approving user.
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();

            $table->string('claim_no', 60)->unique();
            $table->string('category', 60)->nullable();
            $table->text('notes')->nullable();
            $table->json('receipts')->nullable();
            $table->bigInteger('amount_minor')->default(0);
            $table->string('status', 20)->default('draft');

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->timestamp('paid_at')->nullable();

            // Ledger vouchers posted on approval (DR expense / CR payable) and
            // payout (DR payable / CR cash).
            $table->unsignedBigInteger('voucher_id')->nullable();
            $table->unsignedBigInteger('payout_voucher_id')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status'], 'exp_claims_status_index');
            $table->index(['employee_id'], 'exp_claims_employee_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exp_claims');
    }
};
