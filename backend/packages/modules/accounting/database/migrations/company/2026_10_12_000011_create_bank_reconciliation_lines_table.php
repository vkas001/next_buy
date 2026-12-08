<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bank statement lines for a reconciliation. `amount_minor` is a signed integer
 * in minor units: positive = money into the account (book debit), negative =
 * money out (book credit). A line is matched when `voucher_detail_id` is set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_reconciliation_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_reconciliation_id')->constrained('bank_reconciliations')->cascadeOnDelete();
            $table->date('statement_date');
            $table->string('description')->nullable();
            $table->string('reference')->nullable();
            $table->bigInteger('amount_minor');
            $table->unsignedBigInteger('company_account_id')->nullable();
            $table->unsignedBigInteger('voucher_detail_id')->nullable();
            $table->string('match_type', 10)->nullable();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();

            $table->index('bank_reconciliation_id', 'bank_recon_lines_reconciliation_index');
            $table->index('voucher_detail_id', 'bank_recon_lines_voucher_detail_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliation_lines');
    }
};
