<?php

use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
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
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(VoucherType::class)->constrained()->cascadeOnDelete();
            $table->string('reference')->nullable();
            $table->string('number', 50)->unique();
            $table->date('date');
            $table->text('narration')->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('tax_return_period_id')->nullable()->constrained('tax_return_periods')->nullOnDelete();
            $table->boolean('is_locked')->default(false);

            // Money-precision snapshot (R58/R59): the posted voucher freezes
            // the company's factor/scales/rounding so a later
            // CompanyCurrencySetting change never reinterprets history.
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->string('currency_code', 3)->nullable();
            $table->unsignedInteger('amount_factor')->default(100);
            $table->unsignedTinyInteger('calculation_scale')->default(2);
            $table->unsignedTinyInteger('posting_scale')->default(2);
            $table->string('rounding_method')->default('half_up');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vouchers');
    }
};
