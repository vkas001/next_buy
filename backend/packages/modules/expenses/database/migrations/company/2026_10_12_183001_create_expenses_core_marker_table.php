<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expenses module install marker. Tables owned by this module are guarded with an
 * `exp_` prefix (module.yaml table_prefixes), so the marker also proves the
 * company DB ran the expenses migration set.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('expenses_core_marker')) {
            return;
        }

        Schema::create('expenses_core_marker', function (Blueprint $table): void {
            $table->id();
            $table->string('module_key', 60)->default('expenses');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses_core_marker');
    }
};
