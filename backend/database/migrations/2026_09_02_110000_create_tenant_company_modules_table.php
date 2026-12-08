<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-company module activation pivot.
     * Lives in the central DB; company_id is a logical reference (no FK across
     * databases — the company row lives in the tenant DB).
     */
    public function up(): void
    {
        Schema::create('tenant_company_modules', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('app_module_id');
            $table->unsignedBigInteger('company_id');
            $table->string('status')->default('enabled');
            $table->timestamps();

            $table->unique(['tenant_id', 'app_module_id', 'company_id'], 'tcam_unique');
            $table->index(['tenant_id', 'company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_company_modules');
    }
};
