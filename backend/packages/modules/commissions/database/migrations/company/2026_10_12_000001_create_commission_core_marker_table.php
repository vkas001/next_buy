<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Commissions module install marker. Tables owned by this module are guarded
 * with a `commission_` prefix (module.yaml table_prefixes), so the marker also
 * proves the company DB ran the commissions migration set.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commission_core_marker')) {
            return;
        }

        Schema::create('commission_core_marker', function (Blueprint $table): void {
            $table->id();
            $table->string('module_key', 60)->default('commissions');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_core_marker');
    }
};
