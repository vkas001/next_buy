<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An assignable unit (a room, a bed inside a room, a table, a ward, a station).
 * `parent_id` models the room→bed / ward→bed hierarchy. `capacity` is how many
 * concurrent allocations the unit accepts (1 for a room/bed, N for a shared
 * table); `status` is the operator-set live state.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('resources')) {
            return;
        }

        Schema::create('resources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resource_type_id')->constrained('resource_types')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('resources')->nullOnDelete();
            $table->string('code', 60)->unique();
            $table->string('name');
            $table->integer('capacity')->default(1);
            $table->string('status', 20)->default('free'); // free|occupied|reserved|maintenance
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['resource_type_id', 'status'], 'resources_type_status_index');
            $table->index(['parent_id'], 'resources_parent_index');
            $table->index(['is_active'], 'resources_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resources');
    }
};
