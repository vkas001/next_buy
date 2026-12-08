<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Company-wide inventory/posting settings. One singleton row per company
     * database (CompanyScoped), mirroring tax_settings.
     */
    public function up(): void
    {
        if (Schema::hasTable('company_settings')) {
            return;
        }

        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('allow_negative_stock')->default(false);
            $table->string('costing_method', 32)->default('weighted_average');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
