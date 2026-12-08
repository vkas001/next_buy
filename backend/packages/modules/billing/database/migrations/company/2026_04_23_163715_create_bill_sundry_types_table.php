<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_sundry_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('alias')->nullable();
            $table->enum('calc_type', ['flat', 'percentage'])->default('flat');
            $table->enum('apply_on', ['taxable_amount', 'running_total'])->default('taxable_amount');
            $table->enum('nature', ['addition', 'deduction'])->default('addition');
            $table->decimal('default_rate', 8, 3)->nullable();
            $table->foreignIdFor(CompanyAccount::class)->nullable()->constrained()->nullOnDelete();
            $table->boolean('affects_tax_summary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();

            $table->timestamps();

            $table->unique('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_sundry_types');
    }
};
