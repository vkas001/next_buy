<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bank reconciliation header (workstream S9): a statement period for one
 * company-account (the cash/bank ledger bridge) with the statement's opening
 * and closing balances in integer minor units. Reconciliation is read-only over
 * the existing journal — this table stores no ledger effect of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_account_id')->constrained('company_accounts')->cascadeOnDelete();
            // Tenant-tier bank_accounts reference (no cross-DB FK).
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->date('statement_start_date');
            $table->date('statement_end_date');
            $table->bigInteger('opening_balance')->default(0);
            $table->bigInteger('closing_balance')->default(0);
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['company_account_id', 'status'], 'bank_reconciliations_account_status_index');
            $table->index(['statement_start_date', 'statement_end_date'], 'bank_reconciliations_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliations');
    }
};
