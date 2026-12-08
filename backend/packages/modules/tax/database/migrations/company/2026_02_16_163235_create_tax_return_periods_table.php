<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tax_return_periods')) {
            return;
        }

        Schema::create('tax_return_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->cascadeOnDelete();
            $table->string('period_name');
            $table->string('period_type');
            $table->date('start_date_en');
            $table->string('start_date_np')->nullable();
            $table->date('end_date_en');
            $table->string('end_date_np')->nullable();
            $table->string('return_type');
            $table->string('status')->default('open');
            $table->timestamp('filed_at')->nullable();
            $table->foreignId('filed_by')->nullable()->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['fiscal_year_id', 'period_type']);
            $table->index(['return_type', 'status']);
            $table->unique(['fiscal_year_id', 'period_name', 'return_type'], 'tax_return_periods_scope_name_type_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_return_periods');
    }
};
