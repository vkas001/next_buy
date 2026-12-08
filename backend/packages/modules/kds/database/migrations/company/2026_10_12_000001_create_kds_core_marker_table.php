<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KDS module install marker. Tables owned by this module are guarded with a
 * `kds_` prefix (module.yaml table_prefixes), so the marker also proves the
 * company DB ran the KDS migration set.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kds_core_marker')) {
            return;
        }

        Schema::create('kds_core_marker', function (Blueprint $table): void {
            $table->id();
            $table->string('module_key', 60)->default('kds');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kds_core_marker');
    }
};
