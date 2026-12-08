<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resources module install marker. Tables owned by this module are guarded with
 * a `resource_` prefix (module.yaml table_prefixes), so the marker also proves
 * the company DB ran the resources migration set.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('resource_core_marker')) {
            return;
        }

        Schema::create('resource_core_marker', function (Blueprint $table): void {
            $table->id();
            $table->string('module_key', 60)->default('resources');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_core_marker');
    }
};
