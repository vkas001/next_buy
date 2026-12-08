<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tds_categories')) {
            return;
        }

        Schema::create('tds_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('section')->nullable();
            $table->decimal('rate', 10, 2);
            $table->string('applies_to')->nullable();
            $table->foreignIdFor(CompanyAccount::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(CompanyAccount::class, 'payable_company_account_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index('is_active');
            $table->unique('name', 'tds_categories_company_name_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tds_categories');
    }
};
