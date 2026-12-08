<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gift-cards module install marker. Tables owned by this module are guarded with
 * a `gc_` prefix (module.yaml table_prefixes), so the marker also proves the
 * company DB ran the gift-cards migration set.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gc_core_marker')) {
            return;
        }

        Schema::create('gc_core_marker', function (Blueprint $table): void {
            $table->id();
            $table->string('module_key', 60)->default('gift-cards');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gc_core_marker');
    }
};
