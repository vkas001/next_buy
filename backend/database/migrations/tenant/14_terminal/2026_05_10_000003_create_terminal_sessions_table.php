<?php

use App\Models\Tenant\Terminal\Terminal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminal_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->unsignedBigInteger('fiscal_year_id')->nullable()->index();
            $table->foreignIdFor(Terminal::class)->constrained()->cascadeOnDelete();
            $table->string('session_number', 50)->nullable()->unique();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->string('status')->default('open');
            $table->string('token', 255)->nullable()->unique();
            // Actors are tenant-tier users; terminal data is company-tier, so the
            // ids are stored without a cross-tier foreign key.
            $table->unsignedBigInteger('started_by')->nullable();
            $table->unsignedBigInteger('ended_by')->nullable();

            $table->bigInteger('opening_cash_amount')->default(0);
            $table->bigInteger('closing_cash_amount')->default(0);
            $table->bigInteger('expected_cash_amount')->default(0);
            $table->bigInteger('cash_difference')->default(0);
            $table->bigInteger('total_sales')->default(0);
            $table->bigInteger('total_cash_sales')->default(0);
            $table->bigInteger('total_card_sales')->default(0);
            $table->unsignedInteger('total_invoices')->default(0);
            $table->text('opening_notes')->nullable();
            $table->text('closing_notes')->nullable();

            $table->timestamps();
            $table->index(['terminal_id', 'status']);
            $table->index(['terminal_id', 'started_at']);
            $table->index(['started_by', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_sessions');
    }
};
