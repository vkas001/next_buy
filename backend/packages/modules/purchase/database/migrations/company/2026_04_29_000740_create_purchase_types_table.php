<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('alias')->nullable();
            $table->string('print_name')->nullable();
            $table->string('code')->nullable();
            $table->string('purchase_nature');
            $table->string('tax_mode')->nullable();
            $table->foreignId('default_tax_category_id')->nullable()->constrained('tax_categories')->nullOnDelete();
            $table->foreignIdFor(CompanyAccount::class, 'default_company_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_account_group_id')->nullable()->nullOnDelete();
            $table->boolean('inventory_effect')->default(true);
            $table->boolean('accounting_effect')->default(true);
            $table->boolean('bill_sundry_enabled')->default(true);
            $table->boolean('tds_applicable')->default(false);
            $table->boolean('excise_applicable')->default(false);
            $table->boolean('vat_claimable')->default(true);
            $table->boolean('reverse_charge_applicable')->default(false);
            $table->boolean('allow_item_entry')->default(true);
            $table->boolean('allow_service_entry')->default(false);
            $table->boolean('allow_expense_entry')->default(false);
            $table->boolean('require_supplier_invoice_no')->default(false);
            $table->boolean('require_customs_document')->default(false);
            $table->boolean('require_pan_vat_no')->default(false);
            $table->boolean('affect_costing')->default(true);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('document_template_id')->nullable()->constrained('document_templates')->nullOnDelete();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique('name');
            $table->unique('code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_types');
    }
};
