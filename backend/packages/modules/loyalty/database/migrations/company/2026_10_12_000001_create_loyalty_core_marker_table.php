<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loyalty module install marker. Tables owned by this module are guarded with a
 * `loyalty_` prefix (module.yaml table_prefixes), so the marker also proves the
 * company DB ran the loyalty migration set.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loyalty_core_marker')) {
            return;
        }

        Schema::create('loyalty_core_marker', function (Blueprint $table): void {
            $table->id();
            $table->string('module_key', 60)->default('loyalty');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_core_marker');
    }
};
