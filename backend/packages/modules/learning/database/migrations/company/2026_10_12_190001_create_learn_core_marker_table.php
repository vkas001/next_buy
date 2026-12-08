<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Learning module install marker. Tables owned by this module are guarded with a
 * `learn_` prefix (module.yaml table_prefixes), so the marker also proves the
 * module is present for ModuleDatabase::needsMigrations().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('learn_core_marker')) {
            return;
        }

        Schema::create('learn_core_marker', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learn_core_marker');
    }
};
