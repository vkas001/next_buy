<?php

use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(FiscalYear::class)->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('from_branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedBigInteger('to_branch_id')->constrained('branches')->restrictOnDelete();

            $table->string('transfer_no');
            $table->date('transfer_date_en');
            $table->string('transfer_date_np')->nullable();
            $table->string('status')->default('draft');
            $table->text('narration')->nullable();
            $table->foreignId('created_by')->nullable()->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();

            $table->index(['fiscal_year_id']);
            $table->index(['from_branch_id', 'to_branch_id']);
            $table->index(['status', 'transfer_date_en']);
            $table->unique(['fiscal_year_id', 'transfer_no'], 'stock_transfers_company_fy_transfer_no_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
    }
};
