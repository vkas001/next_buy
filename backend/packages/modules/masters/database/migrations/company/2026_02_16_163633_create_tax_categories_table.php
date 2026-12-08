<?php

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
        Schema::create('tax_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->enum('type', ['goods', 'services'])->default('goods');
            $table->double('rate_local', 10, 2)->default(0);
            $table->double('rate_imp_exp', 10, 2)->default(0);
            $table->enum('zero_tax_type', ['exempt', 'nil-rated', 'tax-paid'])->nullable();
            $table->boolean('tax_on_mrp')->default(false);
            $table->double('mrp_tax_rate', 10, 2)->default(0)->comment('Determines the base amount for tax calculation, either MRP or actual amount');
            $table->enum('tax_on_mrp_type', ['inclusive', 'exclusive'])->default('exclusive');
            $table->double('service_tax_rate', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tax_categories');
    }
};
