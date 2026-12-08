<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('party_profiles')) {
            return;
        }

        Schema::create('party_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(CompanyAccount::class)->constrained();
            $table->string('party_type');
            $table->boolean('is_customer')->default(false);
            $table->boolean('is_supplier')->default(false);
            $table->string('pan')->nullable();
            $table->string('vat_number')->nullable();
            $table->string('registration_number')->nullable();
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('mobile')->nullable();
            $table->bigInteger('credit_limit')->default(0);
            $table->integer('credit_days')->default(0);
            $table->bigInteger('opening_due')->default(0);
            $table->string('price_level')->nullable();
            $table->json('attributes')->nullable();
            $table->boolean('tax_exempt')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('company_account_id');
            $table->index('party_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_profiles');
    }
};
