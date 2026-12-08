<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Accounting\Models\Voucher\Voucher;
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
        Schema::create('voucher_details', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Voucher::class)->constrained()->cascadeOnDelete(); // Foreign key to VoucherMaster
            $table->foreignIdFor(CompanyAccount::class)->constrained()->cascadeOnDelete();
            $table->enum('type', ['D', 'C'])->default('D'); // Debit or Credit type
            $table->bigInteger('amount')->nullable();
            $table->text('narration')->nullable();
            $table->timestamps();

            $table->index(['company_account_id', 'voucher_id'], 'idx_vd_account_voucher');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('voucher_details');
    }
};
