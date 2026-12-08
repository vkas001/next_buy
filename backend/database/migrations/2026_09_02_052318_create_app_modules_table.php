<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_modules', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();               // e.g. "tenant-sales-vouchers" | module key for headless rows
            $table->string('module_key')->nullable()->index();  // e.g. "sales" — groups apps into a module
            $table->string('display_name');                 // e.g. "Sales Vouchers"
            $table->string('component_name')->nullable();   // window component; NULL = headless module/gating row (not a launcher entry)
            $table->string('managed_by')->default('seeder')->index(); // 'seeder' | 'module:<key>' | 'app:<key>' | 'type:<type>'
            $table->string('icon')->nullable();             // e.g. "shopping-cart"
            $table->json('realms')->nullable();             // e.g. ["central", "tenant", "company"]
            $table->string('permission')->nullable();       // e.g. "sales_document:view"
            $table->boolean('is_system')->default(true);    // built-in vs installable
            $table->boolean('is_active')->default(true);
            $table->boolean('is_paid')->default(false);     // paid module (payment-gateway)
            $table->string('pricing_model')->nullable();    // one_time | recurring | free
            $table->string('bundle_url')->nullable();       // for future installable packages
            $table->string('integrity')->nullable();        // SRI integrity hash for the frontend bundle
            $table->string('version')->default('1.0.0');
            $table->string('min_kernel_version')->nullable();
            $table->string('min_app_version')->nullable();  // minimum shell version required by the bundle
            $table->json('required_features')->nullable();  // subscription feature codes required
            $table->json('requires')->nullable();           // soft dependencies: must be installed first
            $table->json('suggests')->nullable();           // optional enrichment
            $table->string('install_scope')->default('company');  // 'company' | 'tenant'
            $table->boolean('multi_instance')->default(false);    // allow multiple OS windows of this app
            $table->json('table_prefixes')->nullable();     // DB prefix list for needsMigrations()
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_modules');
    }
};
