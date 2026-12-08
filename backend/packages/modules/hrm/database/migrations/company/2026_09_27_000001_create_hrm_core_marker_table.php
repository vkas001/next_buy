<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Install-detection marker. ModuleDatabase::needsMigrations() looks for
 * `{table_prefix}_core_marker`; the `hrm_` prefix maps to this table, so
 * `module:install` can tell an already-migrated company database from a fresh
 * one (mirrors website_core_marker / tax_core_marker / gateway_core_marker).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_core_marker', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_core_marker');
    }
};
