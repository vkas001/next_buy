<?php

use Ibiz\Modules\Billing\Models\BillSundryType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('bill_sundries');
        Schema::enableForeignKeyConstraints();

        Schema::create('bill_sundries', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('document');

            $table->foreignIdFor(BillSundryType::class)->nullable()->constrained()->nullOnDelete();
            $table->string('label');
            $table->enum('calc_type', ['flat', 'percentage'])->default('flat');
            $table->enum('apply_on', ['taxable_amount', 'running_total'])->default('taxable_amount');
            $table->enum('nature', ['addition', 'deduction'])->default('addition');
            $table->decimal('rate', 8, 3)->nullable();
            $table->bigInteger('amount')->default(0);
            $table->boolean('affects_tax_summary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_sundries');
    }
};
