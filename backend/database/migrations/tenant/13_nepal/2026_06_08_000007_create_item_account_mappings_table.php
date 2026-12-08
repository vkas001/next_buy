<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('item_account_mappings')) {
            return;
        }

        Schema::create('item_account_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignIdFor(CompanyAccount::class, 'sales_company_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(CompanyAccount::class, 'purchase_company_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(CompanyAccount::class, 'inventory_company_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(CompanyAccount::class, 'cogs_company_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(CompanyAccount::class, 'sales_return_company_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(CompanyAccount::class, 'purchase_return_company_account_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('default_vendor_account_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('item_id', 'item_account_mappings_company_branch_item_uq');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_account_mappings');
    }
};

