<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Warehouse module install marker. Tables owned by this module are guarded with
 * a `wh_` prefix (module.yaml table_prefixes), so the marker also proves the
 * company DB ran the warehouse migration set.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wh_core_marker')) {
            return;
        }

        Schema::create('wh_core_marker', function (Blueprint $table): void {
            $table->id();
            $table->string('module_key', 60)->default('warehouse');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wh_core_marker');
    }
};
