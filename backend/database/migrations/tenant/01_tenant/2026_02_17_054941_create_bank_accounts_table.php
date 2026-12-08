<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();

            $table->morphs('bankable');

            // Core Bank Details
            $table->string('bank_name');
            $table->string('account_number');
            $table->string('account_holder_name')->nullable();

            // International/Regional Identifiers
            $table->string('bank_code')->nullable();
            $table->string('branch_name')->nullable();
            $table->string('swift_code')->nullable();
            $table->string('routing_number')->nullable();

            // Settings & Financials
            $table->enum('account_type', ['savings', 'current', 'checking', 'other'])->default('savings');
            $table->bigInteger('opening_balance')->default(0);
            $table->date('opening_balance_date')->nullable();

            // Metadata & Flags
            $table->string('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true)->index(); // Indexed for filtering active accounts
            $table->text('notes')->nullable();

            $table->unique(['bankable_id', 'bankable_type', 'account_number'], 'unique_bank_account');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
    }
};
