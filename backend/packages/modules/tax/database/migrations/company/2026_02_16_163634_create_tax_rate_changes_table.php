<?php

use Ibiz\Modules\Masters\Models\TaxCategory;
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
        Schema::create('tax_rate_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(TaxCategory::class)->constrained()->cascadeOnDelete();
            $table->date('effective_date');
            $table->date('effective_from')->nullable();
            $table->double('rate_local', 10, 2)->default(0);
            $table->double('rate_local_surcharge', 10, 2)->default(0);
            $table->double('rate_imp_exp', 10, 2)->default(0);
            $table->double('rate_imp_exp_surcharge', 10, 2)->default(0);
            $table->enum('zero_tax_type', ['exempt', 'nil-rated', 'tax-paid'])->nullable();
            $table->boolean('tax_on_mrp')->default(false);
            $table->double('mrp_tax_rate', 10, 2)->default(0);
            $table->enum('tax_on_mrp_type', ['inclusive', 'exclusive'])->default('exclusive');
            $table->double('entry_tax_rate', 10, 2)->default(0);
            $table->double('service_tax_rate', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Scoped uniqueness: only one rate change per tax category per effective date per branch
            $table->unique(['tax_category_id', 'effective_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tax_rate_changes');
    }
};
