<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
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
        Schema::create('account_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(CompanyAccount::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(FiscalYear::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Branch::class)->nullable()->constrained()->cascadeOnDelete();
            $table->bigInteger('opening_balance')->default(0);
            $table->enum('opening_balance_type', ['D', 'C'])->default('D');
            $table->bigInteger('previous_year_balance')->default(0);
            $table->enum('previous_year_balance_type', ['D', 'C'])->default('D');
            $table->boolean('is_closed')->default(false)->index();
            $table->date('closed_at')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_balances');
    }
};
