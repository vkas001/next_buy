<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tds_entries')) {
            return;
        }

        Schema::create('tds_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->cascadeOnDelete();
            $table->string('source_type');
            $table->unsignedBigInteger('source_id');
            // party_id references tenant-tier `accounts` (no FK from company DB)
            $table->foreignId('party_id')->nullable()->index();
            $table->foreignId('tds_category_id')->constrained('tds_categories')->cascadeOnDelete();
            $table->bigInteger('base_amount');
            $table->decimal('rate', 10, 2);
            $table->bigInteger('tds_amount');
            $table->date('entry_date_en');
            $table->string('entry_date_np')->nullable();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->string('status')->default('draft');
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->nullOnDelete();
            $table->timestamps();

            $table->index('fiscal_year_id');
            $table->index(['source_type', 'source_id']);
            $table->index(['party_id', 'entry_date_en']);
            $table->index(['status', 'entry_date_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tds_entries');
    }
};
